<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class RetailTaxService
{
    /**
     * GST/HST is always charged on the retail websites for Canadian
     * destinations. Wholesale passes $chargeGstHst from its own setting.
     *
     * @return array{enabled: bool, label: string, jurisdiction: string, rate: float, amount: float, registration_number: ?string, components: array<int, array{label: string, rate: float, amount: float}>}
     */
    public function calculate(float $taxableAmount, string $countryCode, string $province, bool $chargeGstHst = true): array
    {
        $countryCode = strtoupper(trim($countryCode));
        if ($countryCode !== 'CA') {
            return $this->result(false, 'Canadian sales tax', $countryCode, 0, 0);
        }

        $provinceCode = $this->provinceCode($province);
        $tax = config("retail-tax.rates.{$provinceCode}");
        if (! is_array($tax)) {
            throw ValidationException::withMessages([
                'province' => 'Select a valid Canadian province or territory for tax calculation.',
            ]);
        }

        $taxable = max(0, $taxableAmount);
        $components = [];

        // GST/HST by destination province (Canada's place-of-supply rules):
        // e.g. ON 13% HST, NS 14% HST, NB/NL/PE 15% HST, other provinces 5% GST.
        if ($chargeGstHst) {
            $components[] = $this->component((string) $tax['label'], (float) $tax['rate'], $taxable);
        }

        // QST (QC) / PST (BC, SK) / RST (MB) on top, only where registered.
        $provincial = config("retail-tax.provincial.{$provinceCode}");
        if (is_array($provincial) && ($provincial['registered'] ?? false)) {
            $components[] = $this->component((string) $provincial['label'], (float) $provincial['rate'], $taxable);
        }

        if ($components === []) {
            return $this->result(false, (string) $tax['label'], $provinceCode, 0, 0);
        }

        return $this->result(
            true,
            collect($components)->pluck('label')->implode(' + '),
            $provinceCode,
            round(array_sum(array_column($components, 'rate')), 5),
            round(array_sum(array_column($components, 'amount')), 2),
            $components,
        );
    }

    /** @return array{label: string, rate: float, amount: float} */
    private function component(string $label, float $rate, float $taxable): array
    {
        return ['label' => $label, 'rate' => $rate, 'amount' => round($taxable * $rate, 2)];
    }

    public function provinceCode(string $province): string
    {
        $value = strtoupper(trim($province));
        $provinces = [
            'ALBERTA' => 'AB',
            'BRITISH COLUMBIA' => 'BC',
            'MANITOBA' => 'MB',
            'NEW BRUNSWICK' => 'NB',
            'NEWFOUNDLAND AND LABRADOR' => 'NL',
            'NEWFOUNDLAND & LABRADOR' => 'NL',
            'NOVA SCOTIA' => 'NS',
            'NORTHWEST TERRITORIES' => 'NT',
            'NUNAVUT' => 'NU',
            'ONTARIO' => 'ON',
            'PRINCE EDWARD ISLAND' => 'PE',
            'QUEBEC' => 'QC',
            'QUÉBEC' => 'QC',
            'SASKATCHEWAN' => 'SK',
            'YUKON' => 'YT',
        ];

        return $provinces[$value] ?? $value;
    }

    private function result(bool $enabled, string $label, string $jurisdiction, float $rate, float $amount, array $components = []): array
    {
        return [
            'components' => $components,
            'enabled' => $enabled,
            'label' => $label,
            'jurisdiction' => $jurisdiction,
            'rate' => $rate,
            'amount' => $amount,
            'registration_number' => config('retail-tax.registration_number'),
        ];
    }
}
