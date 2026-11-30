import { Head, Link, router, usePage } from '@inertiajs/react';
import { FormEvent, PropsWithChildren, useEffect, useRef, useState } from 'react';

type CartSummaryItem = { id: number; product: string; slug: string; option: string; image: string | null; quantity: number; unitPrice: string; lineTotal: string };
type SharedProps = {
    seoDefaults: { baseUrl: string };
    flash: { status: string | null };
    auth: { user: { id: number; name: string; email: string; avatar: string | null } | null };
    retailStorefront: {
        brandName: string;
        logoUrl: string | null;
        logoAlt: string;
        announcement: string | null;
        cartCount: number;
        cartSummary: { items: CartSummaryItem[]; subtotal: string };
        legalNavigation: { label: string; url: string }[];
        footer: { description: string | null; address: string | null; phone: string | null; email: string | null; copyright: string | null };
    };
};

export default function RetailShell({ children }: PropsWithChildren) {
    const page = usePage<SharedProps>();
    const { flash, retailStorefront, seoDefaults, auth } = page.props;
    const [menuOpen, setMenuOpen] = useState(false);
    const [cartOpen, setCartOpen] = useState(false);
    const [searchOpen, setSearchOpen] = useState(false);
    const [searchQuery, setSearchQuery] = useState(() => new URLSearchParams(page.url.split('?')[1] ?? '').get('q') ?? '');
    const menuRef = useRef<HTMLDivElement>(null);
    const cartRef = useRef<HTMLDivElement>(null);
    const searchRef = useRef<HTMLDivElement>(null);
    const searchInputRef = useRef<HTMLInputElement>(null);
    const path = page.url.split('?')[0];
    const privatePage = /^\/(cart|checkout|orders)(\/|$)/.test(path);

    useEffect(() => {
        function close(event: MouseEvent) {
            if (menuRef.current && !menuRef.current.contains(event.target as Node)) {
                setMenuOpen(false);
            }
            if (cartRef.current && !cartRef.current.contains(event.target as Node)) {
                setCartOpen(false);
            }
            if (searchRef.current && !searchRef.current.contains(event.target as Node)) {
                setSearchOpen(false);
            }
        }

        function closeWithKeyboard(event: KeyboardEvent) {
            if (event.key === 'Escape') {
                setMenuOpen(false);
                setCartOpen(false);
                setSearchOpen(false);
            }
        }

        document.addEventListener('mousedown', close);
        document.addEventListener('keydown', closeWithKeyboard);

        return () => {
            document.removeEventListener('mousedown', close);
            document.removeEventListener('keydown', closeWithKeyboard);
        };
    }, []);

    useEffect(() => {
        if (searchOpen) searchInputRef.current?.focus();
    }, [searchOpen]);

    function submitSearch(event: FormEvent) {
        event.preventDefault();
        const q = searchQuery.trim();
        setSearchOpen(false);
        router.get('/shop', q ? { q } : {});
    }

    return (
        <div className="min-h-screen bg-white text-ink">
            <Head>
                <meta name="theme-color" content="#850001" />
                <meta head-key="robots" name="robots" content={privatePage ? 'noindex,follow' : 'index,follow,max-image-preview:large'} />
                <link head-key="canonical" rel="canonical" href={new URL(path, seoDefaults.baseUrl).toString()} />
            </Head>
            {retailStorefront.announcement && <div className="bg-[#850001] px-6 py-3 text-center text-[14px] font-semibold tracking-[0.22em] text-white uppercase">{retailStorefront.announcement}</div>}
            <header className="sticky top-0 z-40 border-b border-black/10 bg-white/95 backdrop-blur-xl">
                <div className="mx-auto flex max-w-[90rem] items-center justify-between gap-4 px-5 py-4 sm:grid sm:grid-cols-[1fr_auto_1fr] sm:gap-0 sm:px-8 sm:py-2">
                    <nav className="hidden items-center gap-7 text-[15px] font-bold tracking-[0.16em] uppercase lg:flex">
                        <Link href="/shop" className="transition hover:text-[#850001]">Shop</Link>
                        <Link href="/shop?category=wallets" className="transition hover:text-[#850001]">Wallets</Link>
                        <Link href="/shop?category=bags" className="transition hover:text-[#850001]">Bags</Link>
                        <Link href="/shop?category=belts" className="transition hover:text-[#850001]">Belts</Link>
                    </nav>
                    <span className="lg:hidden" aria-hidden="true" />
                    <Link href="/" className="font-display text-left text-[30px] tracking-[0.08em] text-black uppercase sm:text-center sm:text-[36px]" aria-label={retailStorefront.brandName + ' home'}>{retailStorefront.logoUrl ? <img src={retailStorefront.logoUrl} alt={retailStorefront.logoAlt} className="h-9 w-auto sm:mx-auto sm:h-20" /> : retailStorefront.brandName}</Link>
                    <nav className="ml-auto flex items-center justify-end gap-3 sm:gap-5">
                        {/* Desktop: search box always visible in the header. */}
                        <form onSubmit={submitSearch} role="search" className="hidden h-11 w-[15rem] items-center rounded-full border border-black/15 bg-white pr-1 pl-4 transition focus-within:border-black/40 focus-within:ring-2 focus-within:ring-[#850001]/15 lg:flex xl:w-[18rem]">
                            <input type="search" value={searchQuery} onChange={event => setSearchQuery(event.target.value)} placeholder="Search products or SKU" aria-label="Search products" className="min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-black/40" />
                            <button type="submit" aria-label="Search" className="grid size-9 shrink-0 place-items-center rounded-full text-black/60 transition hover:bg-black/5 hover:text-black"><SearchIcon /></button>
                        </form>
                        {/* Mobile / tablet: icon opens a search box next to it. */}
                        <div ref={searchRef} className="relative lg:hidden">
                            <button type="button" onClick={() => { setSearchOpen(open => !open); setMenuOpen(false); setCartOpen(false); }} aria-label="Search products" aria-expanded={searchOpen} className={'grid size-10 place-items-center rounded-full transition ' + (searchOpen ? 'bg-black/5 text-black' : 'text-black/70 hover:text-black')}><SearchIcon /></button>
                            {searchOpen && (
                                <form onSubmit={submitSearch} role="search" className="fixed inset-x-4 top-20 z-50 flex items-center gap-2 rounded-full bg-white p-1.5 shadow-2xl ring-1 ring-black/10 sm:absolute sm:inset-x-auto sm:right-0 sm:top-12 sm:w-[24rem]">
                                    <input ref={searchInputRef} type="search" value={searchQuery} onChange={event => setSearchQuery(event.target.value)} placeholder="Search wallets, bags, belts or SKU" aria-label="Search products" className="min-w-0 flex-1 bg-transparent px-4 py-2 text-sm outline-none" />
                                    <button type="submit" className="rounded-full bg-[#850001] px-5 py-2 text-sm font-bold text-white transition hover:bg-black">Search</button>
                                </form>
                            )}
                        </div>
                        {auth.user ? (
                            <div ref={menuRef} className="relative">
                                <button onClick={() => { setMenuOpen(open => !open); setCartOpen(false); }} aria-label="Account menu" className="grid size-10 place-items-center overflow-hidden rounded-full bg-gradient-to-br from-[#850001] to-black text-sm font-black text-white transition hover:ring-2 hover:ring-[#850001]/30">{auth.user.avatar ? <img src={auth.user.avatar} alt={auth.user.name} className="size-full object-cover" /> : initials(auth.user.name)}</button>
                                {menuOpen && (
                                    <div className="absolute right-0 top-12 w-56 rounded-2xl bg-white p-2 shadow-2xl ring-1 ring-black/10">
                                        <div className="border-b border-black/5 px-3 py-2.5">
                                            <p className="truncate text-sm font-bold">{auth.user.name}</p>
                                            <p className="truncate text-xs text-black/50">{auth.user.email}</p>
                                        </div>
                                        <Link href="/account" onClick={() => setMenuOpen(false)} className="block rounded-xl px-3 py-2.5 text-sm font-bold transition hover:bg-black/5">My account</Link>
                                        <Link href="/account/orders" onClick={() => setMenuOpen(false)} className="block rounded-xl px-3 py-2.5 text-sm font-bold transition hover:bg-black/5">Orders</Link>
                                        <Link href="/account/addresses" onClick={() => setMenuOpen(false)} className="block rounded-xl px-3 py-2.5 text-sm font-bold transition hover:bg-black/5">Addresses</Link>
                                        <button onClick={() => router.post('/account/logout')} className="mt-1 block w-full rounded-xl px-3 py-2.5 text-left text-sm font-bold text-[#850001] transition hover:bg-[#850001]/5">Sign out</button>
                                    </div>
                                )}
                            </div>
                        ) : (
                            <Link href="/account/login" aria-label="Sign in" className="text-black/70 transition hover:text-black"><UserIcon /></Link>
                        )}
                        {retailStorefront.cartCount > 0 ? (
                            <div ref={cartRef} className="relative">
                                <button
                                    type="button"
                                    data-cart-target
                                    onClick={() => { setCartOpen(open => !open); setMenuOpen(false); }}
                                    className="relative flex items-center gap-2 text-[15px] font-bold tracking-[0.14em] uppercase transition hover:text-[#850001]"
                                    aria-label={`Bag with ${retailStorefront.cartCount} items`}
                                    aria-expanded={cartOpen}
                                    aria-controls="retail-header-cart-summary"
                                >
                                    <BagIcon /><span className="hidden sm:inline">Bag</span>
                                    <span className="absolute -top-2 -right-2 grid size-4 place-items-center rounded-full bg-[#850001] text-[8px] text-white">{retailStorefront.cartCount}</span>
                                </button>

                                {cartOpen && (
                                    <div id="retail-header-cart-summary" className="absolute right-0 top-10 z-[60] w-[min(24rem,calc(100vw-2.5rem))] overflow-hidden rounded-3xl bg-white text-left tracking-normal text-black normal-case shadow-2xl ring-1 ring-black/10">
                                        <div className="flex items-center justify-between border-b border-black/10 px-5 py-4">
                                            <div>
                                                <p className="font-display text-xl font-bold">Bag summary</p>
                                                <p className="text-xs font-normal text-black/50">{retailStorefront.cartCount} {retailStorefront.cartCount === 1 ? 'item' : 'items'}</p>
                                            </div>
                                            <Link href="/cart" onClick={() => setCartOpen(false)} className="text-xs font-bold text-[#850001]">View bag</Link>
                                        </div>

                                        <div className="max-h-80 divide-y divide-black/5 overflow-y-auto px-5">
                                            {retailStorefront.cartSummary.items.map(item => (
                                                <article key={item.id} className="grid grid-cols-[3.5rem_1fr_auto] gap-3 py-4">
                                                    <Link href={`/products/${item.slug}`} onClick={() => setCartOpen(false)} className="aspect-square overflow-hidden rounded-xl bg-leather-50">
                                                        {item.image && <img src={item.image} alt="" className="h-full w-full object-contain p-1" />}
                                                    </Link>
                                                    <div className="min-w-0">
                                                        <Link href={`/products/${item.slug}`} onClick={() => setCartOpen(false)} className="font-display block truncate text-base font-bold">{item.product}</Link>
                                                        <p className="mt-1 truncate text-xs font-normal text-black/50">{item.option}</p>
                                                        <p className="mt-1 text-xs font-normal text-black/50">Qty {item.quantity} × ${item.unitPrice}</p>
                                                    </div>
                                                    <p className="text-sm font-bold">${item.lineTotal}</p>
                                                </article>
                                            ))}
                                        </div>

                                        <div className="border-t border-black/10 bg-leather-50 p-5">
                                            <div className="flex items-center justify-between text-sm">
                                                <span className="font-normal text-black/60">Subtotal</span>
                                                <strong>${retailStorefront.cartSummary.subtotal} CAD</strong>
                                            </div>
                                            <div className="mt-4 grid grid-cols-2 gap-3">
                                                <button type="button" onClick={() => setCartOpen(false)} className="rounded-full border border-leather-900/20 bg-white px-3 py-3 text-center text-xs font-bold sm:text-sm">Continue shopping</button>
                                                <Link href="/checkout" onClick={() => setCartOpen(false)} className="rounded-full bg-leather-900 px-3 py-3 text-center text-xs font-bold text-white sm:text-sm">Go to checkout</Link>
                                            </div>
                                        </div>
                                    </div>
                                )}
                            </div>
                        ) : (
                            <Link href="/cart" data-cart-target className="relative flex items-center gap-2 text-[15px] font-bold tracking-[0.14em] uppercase transition hover:text-[#850001]">
                                <BagIcon /><span className="hidden sm:inline">Bag</span>
                            </Link>
                        )}
                    </nav>
                </div>
                <nav className="flex justify-start gap-7 overflow-x-auto whitespace-nowrap border-t border-black/5 px-4 py-3 text-[14px] font-bold tracking-[0.16em] uppercase sm:justify-center lg:hidden"><Link href="/shop">Shop</Link><Link href="/shop?category=wallets">Wallets</Link><Link href="/shop?category=bags">Bags</Link><Link href="/shop?category=belts">Belts</Link></nav>
            </header>
            {flash.status && <div className="border-b border-green-900/10 bg-green-50 px-6 py-3 text-center text-sm font-bold text-green-900">{flash.status}</div>}
            {children}
            <footer className="border-t-4 border-[#850001] bg-[#f5f5f5] px-6 py-14 text-black sm:py-20">
                <div className="mx-auto grid max-w-7xl gap-12 md:grid-cols-[1.4fr_1fr_1fr]">
                    <div><p className="font-display text-3xl tracking-wide uppercase">{retailStorefront.brandName}</p>{retailStorefront.footer.description && <p className="mt-4 max-w-sm text-sm leading-6 text-black/55">{retailStorefront.footer.description}</p>}{retailStorefront.footer.address && <p className="mt-4 text-xs text-black/45">{retailStorefront.footer.address}</p>}</div>
                    <div><p className="text-[10px] font-bold tracking-[0.2em] uppercase">Customer care</p><div className="mt-5 flex flex-col gap-3 text-xs text-black/60">{retailStorefront.legalNavigation.map(item => <Link key={item.url} href={item.url} className="hover:text-black">{item.label}</Link>)}</div></div>
                    <div><p className="text-[10px] font-bold tracking-[0.2em] uppercase">Contact</p><div className="mt-5 flex flex-col gap-3 text-xs text-black/60">{retailStorefront.footer.email && <a href={`mailto:${retailStorefront.footer.email}`} className="hover:text-black">{retailStorefront.footer.email}</a>}{retailStorefront.footer.phone && <a href={`tel:${retailStorefront.footer.phone}`} className="hover:text-black">{retailStorefront.footer.phone}</a>}<Link href="/shop" className="hover:text-black">Shop all</Link></div></div>
                </div>
                <div className="mx-auto mt-14 flex max-w-7xl flex-col justify-between gap-3 border-t border-black/10 pt-6 text-[10px] tracking-wide text-black/40 sm:flex-row"><p>© {new Date().getFullYear()} {retailStorefront.footer.copyright || retailStorefront.brandName}</p><p>Canada · CAD</p></div>
            </footer>
        </div>
    );
}

function SearchIcon() {
    return <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" className="size-5" aria-hidden="true"><circle cx="11" cy="11" r="6.5" /><path d="m16 16 4 4" /></svg>;
}

function UserIcon() {
    return <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" className="size-6" aria-hidden="true"><circle cx="12" cy="8" r="3.5" /><path d="M5 20c1.5-3 4-4.5 7-4.5s5.5 1.5 7 4.5" /></svg>;
}

function BagIcon() {
    return <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" className="size-5" aria-hidden="true"><path d="M5 8.5h14l-1 12H6l-1-12Z" /><path d="M9 9V6a3 3 0 0 1 6 0v3" /></svg>;
}

function initials(name: string) {
    return name.trim().split(/\s+/).slice(0, 2).map(part => part[0]?.toUpperCase()).join('') || 'U';
}
