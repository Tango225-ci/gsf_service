<?php

namespace App\Support;

use App\Enums\PricingMode;
use App\Models\PriceRule;
use App\Models\Proposal;
use App\Models\Service;
use App\Models\ServiceOption;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Montants d'une demande au moment de son envoi (docs/SCHEMA-BDD.md § 9).
 *
 * - Prix fixe : formule (ou prix du catalogue) + options + frais officiels + frais GSF fixes, payés en totalité.
 * - Prix à l'unité : prix × quantité, frais GSF fixes ; acompte (30 % par défaut) puis solde.
 * - « À partir de » et « Sur devis », ou une option qui fait passer sur devis : pas de montant,
 *   l'agent enverra une proposition.
 *
 * Frais GSF : toujours un montant fixe, jamais un pourcentage. Haute saison : pas encore appliquée.
 */
class RequestPricing
{
    /**
     * @param  Collection<int, ServiceOption>  $options
     * @return array{amount: int, official_fees: int, fee: int, quote: bool, paid_in_full: bool, deposit_percent: int}
     */
    public function item(Service $service, ?PriceRule $priceRule, Collection $options, int $quantity): array
    {
        $quote = $service->pricing_mode->needsProposal()
            || $options->contains(fn (ServiceOption $option): bool => $option->kind === 'switch_to_quote');

        $depositPercent = $service->deposit_percent ?? (int) Setting::get('default_deposit_percent', 30);

        if ($quote) {
            return ['amount' => 0, 'official_fees' => 0, 'fee' => 0, 'quote' => true, 'paid_in_full' => false, 'deposit_percent' => $depositPercent];
        }

        $unitPrice = $priceRule?->client_price ?? (int) $service->display_price;
        $extras = (int) $options->whereIn('kind', ['supplement', 'checkbox'])->sum('amount');
        $quantity = $service->pricing_mode === PricingMode::PerUnit ? max(1, $quantity) : 1;

        return [
            'amount' => ($unitPrice + $extras) * $quantity,
            'official_fees' => (int) $service->officialFees->sum('amount'),
            'fee' => (int) $service->fixed_service_fee,
            'quote' => false,
            'paid_in_full' => $service->pricing_mode->isPaidInFullAtOrder(),
            'deposit_percent' => $depositPercent,
        ];
    }

    /**
     * Totaux de la demande. Le prix fixe, les frais officiels et tous les frais GSF sont réglés
     * avec l'acompte ; le solde ne porte que sur la part restante des prestations à l'unité.
     *
     * @param  list<array{amount: int, official_fees: int, fee: int, quote: bool, paid_in_full: bool, deposit_percent: int}>  $items
     * @return array{subtotal: int, fee_amount: int, total: int, deposit_amount: int, balance_amount: int, complete: bool}
     */
    public function totals(array $items): array
    {
        $subtotal = 0;
        $fees = 0;
        $deposit = 0;
        $balance = 0;

        foreach ($items as $item) {
            $subtotal += $item['amount'] + $item['official_fees'];
            $fees += $item['fee'];

            if ($item['paid_in_full']) {
                $deposit += $item['amount'] + $item['official_fees'];
            } else {
                $itemDeposit = (int) round($item['amount'] * $item['deposit_percent'] / 100);
                $deposit += $itemDeposit + $item['official_fees'];
                $balance += $item['amount'] - $itemDeposit;
            }
        }

        return [
            'subtotal' => $subtotal,
            'fee_amount' => $fees,
            'total' => $subtotal + $fees,
            'deposit_amount' => $deposit + $fees,
            'balance_amount' => $balance,
            'complete' => ! collect($items)->contains('quote', true),
        ];
    }

    /**
     * Une proposition acceptée, sous la forme d'une ligne pour totals() : prestations, frais officiels
     * et frais GSF qu'elle fixe, avec son acompte.
     *
     * @return array{amount: int, official_fees: int, fee: int, quote: bool, paid_in_full: bool, deposit_percent: int}
     */
    public function proposal(Proposal $proposal): array
    {
        return [
            'amount' => $proposal->servicesAmount(),
            'official_fees' => $proposal->officialFees(),
            'fee' => (int) $proposal->service_fee,
            'quote' => false,
            'paid_in_full' => false,
            'deposit_percent' => (int) $proposal->deposit_percent,
        ];
    }
}
