import { getStatesOfCountry } from '@countrystatecity/countries-browser';
import { useEffect, useState } from 'react';

export type Region = { name: string; code: string };

/**
 * Format a phone number while typing. Canada/USA numbers become 416-555-0100
 * (or +1 416-555-0100); other countries keep digits, spaces and a leading +.
 */
export function formatPhone(value: string, countryCode: string): string {
    const north = ['CA', 'US'].includes(countryCode.toUpperCase());
    if (!north) return value.replace(/[^\d+\s()-]/g, '').slice(0, 25);

    let digits = value.replace(/\D/g, '');
    const prefix = digits.length > 10 && digits.startsWith('1') ? '+1 ' : '';
    if (prefix) digits = digits.slice(1);
    digits = digits.slice(0, 10);

    if (digits.length <= 3) return prefix + digits;
    if (digits.length <= 6) return `${prefix}${digits.slice(0, 3)}-${digits.slice(3)}`;

    return `${prefix}${digits.slice(0, 3)}-${digits.slice(3, 6)}-${digits.slice(6)}`;
}

/** Provinces/territories (Canada) or states (USA) for a dropdown; empty for other countries. */
export function useRegions(countryCode: string): Region[] {
    const [regions, setRegions] = useState<Region[]>([]);
    const code = countryCode.toUpperCase();

    useEffect(() => {
        if (code !== 'CA' && code !== 'US') {
            setRegions([]);
            return;
        }

        let active = true;
        getStatesOfCountry(code).then((states) => {
            if (!active) return;
            setRegions(
                states
                    // USA: the 50 states + DC, not outlying territories.
                    .filter((state) => code === 'CA' || ['state', 'district'].includes(String(state.type)))
                    .map((state) => ({ name: state.name, code: state.iso2 }))
                    .sort((a, b) => a.name.localeCompare(b.name)),
            );
        });

        return () => {
            active = false;
        };
    }, [code]);

    return regions;
}

export function regionLabel(countryCode: string): string {
    const code = countryCode.toUpperCase();
    if (code === 'CA') return 'Province / Territory';
    if (code === 'US') return 'State';

    return 'Region / County (optional)';
}
