<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class WholesaleCatalogController extends Controller
{
    public function download(Request $request, string $token): Response
    {
        abort_unless($request->user('admin'), 403);

        $data = Cache::pull('wholesale-catalog-download:'.$token);
        abort_unless(is_array($data), 404);

        // A full catalog (hundreds of products with images) needs more than PHP's
        // default 128 MB / 30 s to render with Dompdf.
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        $query = Product::query()
            ->where('is_active', true)
            ->where(Product::activeColumn('wholesale'), true)
            ->whereIn('visibility', ['wholesale', 'both'])
            ->whereIn('id', $data['product_ids'] ?? [])
            ->with([
                'primaryMedia:id,disk,path,alt_text',
                'images:id,product_id,media_asset_id,path,alt_text,position',
                'images.mediaAsset:id,disk,path,alt_text,title',
                'variants' => fn ($query) => $query->where('is_active', true)->where('is_available_wholesale', true)->orderBy('id'),
            ])
            ->orderBy('name');

        if (filled($data['category_id'] ?? null)) {
            $query->whereHas('categories', fn ($categories) => $categories->whereKey($data['category_id']));
        }

        $products = $query->get()->map(function (Product $product): array {
            $product->name = $this->safeUtf8($product->name);
            $product->sku = $this->safeUtf8($product->sku);
            $product->description = $this->safeUtf8($product->description);

            foreach ($product->variants as $variant) {
                $variant->color = $this->safeUtf8($variant->color);
                $variant->sizes = collect($variant->sizes ?? [])
                    ->map(fn ($size): string => $this->safeUtf8((string) $size))
                    ->all();
            }

            $images = collect([$product->primaryImageUrl(), ...$product->images->map->url()->all()])
                ->filter()
                ->unique()
                ->take(2)
                ->map(fn (string $url): array => $this->pdfImage($this->localImagePath($url)))
                ->values();

            return ['product' => $product, 'images' => $images];
        });

        abort_if($products->isEmpty(), 422, 'Select at least one wholesale product.');

        $date = Carbon::parse($data['catalog_date']);

        return Pdf::setOption(['isRemoteEnabled' => true, 'chroot' => $this->pdfChroot()])
            ->loadView('pdf.wholesale-catalog', [
                'products' => $products,
                'catalogDate' => $date,
                'showPrices' => (bool) ($data['show_prices'] ?? true),
                'showStock' => (bool) ($data['show_stock'] ?? false),
                'company' => config('commerce.company'),
            ])
            ->setPaper('letter')
            ->download('IGI-Canada-Wholesale-Catalog-'.$date->format('Y-m-d').'.pdf');
    }

    /** Size of the square image frame inside each catalog image box, in PDF px. */
    private const IMAGE_FRAME = 103;

    /**
     * Image source plus the size to draw it at: fitted inside the square frame
     * at the image's own proportions (Dompdf ignores object-fit). When the size
     * cannot be read, only the width is set and Dompdf keeps the proportions.
     *
     * @return array{src: string, width: int, height: ?int, offset: int}
     */
    private function pdfImage(string $src): array
    {
        $frame = self::IMAGE_FRAME;
        $info = is_file($src) ? @getimagesize($src) : false;

        if (! $info || $info[0] < 1 || $info[1] < 1) {
            return ['src' => $src, 'width' => $frame, 'height' => null, 'offset' => 0];
        }

        $scale = $frame / max($info[0], $info[1]);
        $width = max(1, (int) round($info[0] * $scale));
        $height = max(1, (int) round($info[1] * $scale));

        return ['src' => $src, 'width' => $width, 'height' => $height, 'offset' => intdiv($frame - $height, 2)];
    }

    /**
     * Point Dompdf at the image file on disk when it lives in public/, instead of
     * downloading it from our own website over HTTP for every product.
     */
    private function localImagePath(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            return $url;
        }

        $host = parse_url($url, PHP_URL_HOST);
        $ownHosts = collect([
            parse_url((string) config('app.url'), PHP_URL_HOST),
            parse_url((string) config('storefronts.legacy_asset_url'), PHP_URL_HOST),
            config('storefronts.wholesale.domain'),
            ...config('storefronts.wholesale.aliases', []),
        ])->filter()->map(fn ($value): string => strtolower((string) $value));

        if ($host !== null && ! $ownHosts->contains(strtolower($host))) {
            return $url;
        }

        $relative = ltrim((string) preg_replace('#/+#', '/', rawurldecode($path)), '/');
        if ($relative === '' || preg_match('#(^|/)\.\.(/|$)#', $relative)) {
            return $url;
        }

        $file = public_path($relative);
        if (! is_file($file) || ! ($real = realpath($file))) {
            return $url;
        }

        return $this->thumbnail($real) ?? $real;
    }

    /**
     * Images show at ~1.5 inches in the catalog, so embed a 300px JPEG instead of
     * the full-size original. Keeps the PDF small and rendering fast. Thumbnails
     * are cached in storage and rebuilt when the original changes.
     *
     * The thumbnail is a white 300x300 square with the photo centred at its own
     * proportions: Dompdf ignores object-fit, so a non-square image placed in
     * the square frame would otherwise be stretched.
     */
    private function thumbnail(string $source): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $dir = storage_path('app/catalog-thumbnails');
        $target = $dir.'/'.sha1($source.'|'.filemtime($source).'|300-square').'.jpg';
        if (is_file($target)) {
            return $target;
        }

        $info = @getimagesize($source);
        if (! $info || $info[0] < 1 || $info[1] < 1) {
            return null;
        }

        $image = @imagecreatefromstring((string) file_get_contents($source));
        if (! $image) {
            return null;
        }

        $scale = min(1, 300 / max($info[0], $info[1]));
        $width = max(1, (int) round($info[0] * $scale));
        $height = max(1, (int) round($info[1] * $scale));

        // White square canvas (also keeps transparent PNG/GIF images from turning
        // black in JPEG), with the photo centred at its original proportions.
        $side = max($width, $height);
        $thumb = imagecreatetruecolor($side, $side);
        imagefill($thumb, 0, 0, imagecolorallocate($thumb, 255, 255, 255));
        imagecopyresampled($thumb, $image, intdiv($side - $width, 2), intdiv($side - $height, 2), 0, 0, $width, $height, $info[0], $info[1]);

        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $saved = @imagejpeg($thumb, $target, 82);
        imagedestroy($image);
        imagedestroy($thumb);

        return $saved ? $target : null;
    }

    /**
     * Folders Dompdf may read local images from. public/upload and public/storage
     * are often symlinks to folders outside the app, so include their real paths.
     *
     * @return array<int, string>
     */
    private function pdfChroot(): array
    {
        return collect([base_path(), public_path(), public_path('upload'), public_path('storage')])
            ->map(fn (string $dir): string|false => realpath($dir))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function safeUtf8(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $value);

        return is_string($clean) ? $clean : '';
    }
}
