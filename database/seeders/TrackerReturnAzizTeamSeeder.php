<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\ReturnShipment;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TrackerReturnAzizTeamSeeder extends Seeder
{
    public function run(): void
    {
        $jsonPath = database_path('seeders/data/tracker_return_aziz_team.json');
        if (! file_exists($jsonPath)) {
            $this->command?->error("File dataset tidak ditemukan: {$jsonPath}");
            return;
        }

        $payload = json_decode((string) file_get_contents($jsonPath), true);
        $rows = is_array($payload['returns'] ?? null) ? $payload['returns'] : [];
        if (empty($rows)) {
            return;
        }

        $team = Team::where('code', 'TIM-AZIZ')->with('members')->first();
        if (! $team) {
            return;
        }

        $creatorId = User::where('email', 'accounting@gmail.com')->value('id')
            ?? User::where('email', 'de-aziz@gmail.com')->value('id')
            ?? User::value('id');

        // Build lookup map from team member names and aliases to user_id
        $userByAlias = [];
        foreach ($team->members as $member) {
            $userByAlias[mb_strtolower(trim($member->name))] = $member->id;
            if ($member->cs_code) {
                $userByAlias[mb_strtolower(trim($member->cs_code))] = $member->id;
            }
            foreach ((array) ($member->aliases_json ?? []) as $alias) {
                $a = mb_strtolower(trim((string) $alias));
                if ($a !== '') {
                    $userByAlias[$a] = $member->id;
                }
            }
        }

        // Index existing TIM-AZIZ orders by tracking_number (for direct linking)
        $ordersByResi = Order::withoutGlobalScopes()
            ->where('team_id', $team->id)
            ->whereNotNull('tracking_number')
            ->get(['id', 'tracking_number'])
            ->keyBy(fn (Order $o) => strtoupper(trim((string) $o->tracking_number)));

        DB::transaction(function () use ($rows, $team, $creatorId, $userByAlias, $ordersByResi) {
            // Reset seeded return tracker records for TIM-AZIZ cleanly so repeated runs are 100% idempotent
            ReturnShipment::withoutGlobalScopes()
                ->where('team_id', $team->id)
                ->delete();

            foreach ($rows as $row) {
                $picName = trim((string) ($row['pic_name'] ?? ''));
                $picUserId = $this->resolvePicUserId($picName, $userByAlias);

                $resi = trim((string) ($row['tracking_number'] ?? '')) ?: null;
                $matchedOrder = $resi ? $ordersByResi->get(strtoupper($resi)) : null;

                $wholeBoxes = round((float) ($row['whole_boxes'] ?? 0), 2);
                $sachets = max(0, (int) ($row['sachets'] ?? 0));
                $shippingCost = round((float) ($row['shipping_cost'] ?? 0), 2);
                $returnShippingCost = round((float) ($row['return_shipping_cost'] ?? $shippingCost), 2);
                $orderDate = ! empty($row['order_date']) ? (string) $row['order_date'] : null;
                $returnReportedDate = (string) ($row['return_reported_date'] ?? now()->toDateString());

                $derived = ReturnShipment::calculateDerivedMetrics(
                    $wholeBoxes,
                    $sachets,
                    $shippingCost,
                    $returnShippingCost,
                    $orderDate,
                    $returnReportedDate
                );

                $closingType = strtoupper(trim((string) ($row['closing_type'] ?? 'O')));
                if (! in_array($closingType, ['O', 'F', 'R', 'F_DB', 'R_DB'], true)) {
                    $closingType = 'O';
                }

                ReturnShipment::withoutGlobalScopes()->create([
                    'team_id' => $team->id,
                    'order_id' => $matchedOrder?->id,
                    'order_ref' => ! empty($row['order_ref']) ? trim((string) $row['order_ref']) : null,
                    'tracking_number' => $resi,
                    'order_date' => $orderDate,
                    'return_reported_date' => $returnReportedDate,
                    'days_to_return' => $derived['days_to_return'],
                    'customer_name' => trim((string) ($row['customer_name'] ?? 'Customer')),
                    'product_label' => trim((string) ($row['product_label'] ?? 'Lainnya')),
                    'whole_boxes' => $wholeBoxes,
                    'sachets' => $sachets,
                    'total_box' => $derived['total_box'],
                    'pic_user_id' => $picUserId,
                    'pic_name' => $picName !== '' ? $picName : 'Lainnya',
                    'division' => trim((string) ($row['division'] ?? 'Advertiser')) ?: 'Advertiser',
                    'closing_type' => $closingType,
                    'shipping_cost' => $shippingCost,
                    'return_shipping_cost' => $returnShippingCost,
                    'profit_loss' => $derived['profit_loss'],
                    'return_reason' => trim((string) ($row['return_reason'] ?? 'Lainnya')) ?: 'Lainnya',
                    'return_status' => ReturnShipment::normalizeStatusKey((string) ($row['return_status'] ?? '')),
                    'notes' => null,
                    'created_by_user_id' => $creatorId,
                    'updated_by_user_id' => $creatorId,
                ]);
            }
        });
    }

    /**
     * @param array<string, int> $userByAlias
     */
    private function resolvePicUserId(string $picName, array $userByAlias): ?int
    {
        $clean = mb_strtolower(trim($picName));
        if ($clean === '') {
            return null;
        }

        if (isset($userByAlias[$clean])) {
            return $userByAlias[$clean];
        }

        // Handle variants like "Via (Dili)" -> "via"
        $base = trim(preg_replace('/\s*\([^)]*\)\s*/', ' ', $clean) ?? $clean);
        if (isset($userByAlias[$base])) {
            return $userByAlias[$base];
        }

        $firstToken = explode(' ', $base)[0] ?? '';
        if ($firstToken !== '' && isset($userByAlias[$firstToken])) {
            return $userByAlias[$firstToken];
        }

        return null;
    }
}

