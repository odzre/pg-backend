<?php

namespace App\Services;

/**
 * Calculates the internal admin fee applied on top of the provider's own fee.
 *
 * Configured via `config('payment.fee')` and overridable from the admin panel.
 * Type is either "percentage" or "fixed".
 */
class FeeService
{
    public function __construct(protected SettingsService $settings)
    {
    }

    public function calculate(int|float|string $amount): string
    {
        $type = (string) $this->settings->get('payment.fee_type', config('payment.fee.type', 'percentage'));
        $value = (float) $this->settings->get('payment.fee_value', config('payment.fee.value', 0));

        if ($type === 'fixed') {
            $feeCents = (int) round($value * 100);
        } else {
            $feeCents = (int) round($this->toCents($amount) * $value / 100);
        }

        return number_format($feeCents / 100, 2, '.', '');
    }

    public function netAmount(int|float|string $amount): string
    {
        $amountCents = $this->toCents($amount);
        $feeCents = $this->toCents($this->calculate($amount));

        return number_format(($amountCents - $feeCents) / 100, 2, '.', '');
    }

    protected function toCents(int|float|string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
