<?php

namespace Tests\Unit;

use App\Services\RetailTaxService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RetailTaxServiceTest extends TestCase
{
    public function test_it_uses_current_destination_based_gst_and_hst_rates(): void
    {
        config()->set('retail-tax.gst_hst_registered', true);
        $taxes = app(RetailTaxService::class);

        $this->assertSame(['HST', 0.13, 13.0], $this->summary($taxes->calculate(100, 'CA', 'Ontario')));
        $this->assertSame(['HST', 0.14, 14.0], $this->summary($taxes->calculate(100, 'CA', 'NS')));
        $this->assertSame(['HST', 0.15, 15.0], $this->summary($taxes->calculate(100, 'CA', 'New Brunswick')));
        $this->assertSame(['GST', 0.05, 5.0], $this->summary($taxes->calculate(100, 'CA', 'Alberta')));
    }

    public function test_provincial_taxes_are_added_only_when_registered(): void
    {
        config()->set('retail-tax.gst_hst_registered', true);
        $taxes = app(RetailTaxService::class);

        // Not registered for QST/PST: GST only.
        $this->assertSame(['GST', 0.05, 5.0], $this->summary($taxes->calculate(100, 'CA', 'Quebec')));

        config()->set('retail-tax.provincial.QC.registered', true);
        config()->set('retail-tax.provincial.BC.registered', true);

        $quebec = $taxes->calculate(100, 'CA', 'Quebec');
        $this->assertSame(['GST + QST', 0.14975, 14.98], $this->summary($quebec));
        $this->assertSame([['label' => 'GST', 'rate' => 0.05, 'amount' => 5.0], ['label' => 'QST', 'rate' => 0.09975, 'amount' => 9.98]], $quebec['components']);

        $this->assertSame(['GST + PST', 0.12, 12.0], $this->summary($taxes->calculate(100, 'CA', 'BC')));
        // HST provinces and unregistered provinces are unaffected.
        $this->assertSame(['HST', 0.13, 13.0], $this->summary($taxes->calculate(100, 'CA', 'Ontario')));
        $this->assertSame(['GST', 0.05, 5.0], $this->summary($taxes->calculate(100, 'CA', 'Saskatchewan')));
        $this->assertSame(0.0, $taxes->calculate(100, 'US', 'New York')['amount']);
    }

    public function test_tax_collection_stays_off_until_registration_is_confirmed(): void
    {
        config()->set('retail-tax.gst_hst_registered', false);

        $result = app(RetailTaxService::class)->calculate(100, 'CA', 'Ontario');

        $this->assertFalse($result['enabled']);
        $this->assertSame(0.0, $result['rate']);
        $this->assertSame(0.0, $result['amount']);
    }

    public function test_canadian_tax_is_not_charged_for_a_us_destination(): void
    {
        config()->set('retail-tax.gst_hst_registered', true);

        $result = app(RetailTaxService::class)->calculate(100, 'US', 'New York');

        $this->assertFalse($result['enabled']);
        $this->assertSame(0.0, $result['amount']);
    }

    public function test_an_unknown_canadian_province_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        app(RetailTaxService::class)->calculate(100, 'CA', 'Unknown');
    }

    private function summary(array $result): array
    {
        return [$result['label'], $result['rate'], $result['amount']];
    }
}
