<?php
namespace DnbookingNamespace\Component\Dnbooking\Administrator\Helper;

\defined('_JEXEC') or die;

/** Shared, currency-rounded calculation for bookings and all documents. */
class PricingHelper
{
    public static function tiers($rows): array
    {
        $tiers = [];
        foreach ((array) $rows as $row) {
            $row = (array) $row;
            $minimum = $row['persons'] ?? '';
            $price = str_replace(',', '.', (string) ($row['price'] ?? ''));
            if (!preg_match('/^[1-9][0-9]*$/', (string) $minimum)
                || !preg_match('/^[0-9]+(?:\.[0-9]{1,2})?$/', $price)
                || isset($tiers[(int) $minimum])) {
                throw new \InvalidArgumentException('COM_DNBOOKING_PRICING_TIERS_INVALID');
            }
            $tiers[(int) $minimum] = (float) $price;
        }
        if (!$tiers || !isset($tiers[1])) {
            throw new \InvalidArgumentException('COM_DNBOOKING_PRICING_TIERS_INVALID');
        }
        ksort($tiers, SORT_NUMERIC);
        return $tiers;
    }

    public static function infos($infos): array
    {
        return is_string($infos) ? (json_decode($infos, true) ?: []) : (array) $infos;
    }

    public static function calculate($infos, $room, $extrasTotal, $holiday, $params, $legacy = false): array
    {
        $infos = self::infos($infos);
        $room = (array) $room;
        $packageCount = max(0, (int) ($infos['visitorsPackage'] ?? 0));
        $admissionCount = max(0, (int) ($infos['visitors'] ?? 0));
        $suffix = $holiday ? 'custom' : 'regular';
        $mode = $legacy ? 'daily' : $params->get('packagepricingmode', 'daily');
        $package = (float) $params->get('packageprice' . $suffix, 0);
        $minimum = null;
        if ($mode === 'tiered') {
            foreach (self::tiers($params->get('packagepricetiers', [])) as $from => $price) {
                if ($from > max(1, $packageCount)) {
                    break;
                }
                $package = $price;
                $minimum = $from;
            }
        }
        $admission = round((float) $params->get('admissionprice' . $suffix, 0), 2);
        $package = round($package, 2);
        $roomPrice = round((float) ($room['price' . $suffix] ?? 0), 2);
        $packageTotal = round($package * $packageCount, 2);
        $admissionTotal = round($admission * $admissionCount, 2);
        $extrasTotal = round((float) $extrasTotal, 2);
        return [
            'version' => 1, 'mode' => $mode, 'tier_minimum' => $minimum,
            'package_unit' => $package, 'package_total' => $packageTotal,
            'admission_unit' => $admission, 'admission_total' => $admissionTotal,
            'room_total' => $roomPrice, 'extras_total' => $extrasTotal,
            'total' => round($packageTotal + $admissionTotal + $roomPrice + $extrasTotal, 2),
        ];
    }

    /** Only persisted records may use their server-created price snapshot. */
    public static function snapshot($item): ?array
    {
        $item = (array) $item;
        $infos = self::infos($item['additional_info'] ?? []);
        $snapshot = $infos['_pricing'] ?? null;
        return !empty($item['id']) && is_array($snapshot) && ($snapshot['version'] ?? 0) === 1
            ? $snapshot : null;
    }

    /** Price-relevant input changes trigger recalculation; administrative edits do not. */
    public static function fingerprint($item): string
    {
        $item = (array) $item;
        $infos = self::infos($item['additional_info'] ?? []);
        $extras = [];
        foreach (self::infos($item['extras_ids'] ?? []) as $extra) {
            $extra = (array) $extra;
            if ((int) ($extra['extra_count'] ?? 0) > 0) {
                $id = (int) $extra['extra_id'];
                $extras[$id] = ($extras[$id] ?? 0) + (int) $extra['extra_count'];
            }
        }
        ksort($extras);
        return hash('sha256', json_encode([
            (string) ($item['reservation_date'] ?? ''), (int) ($item['room_id'] ?? 0),
            (int) ($infos['visitorsPackage'] ?? 0), (int) ($infos['visitors'] ?? 0), $extras,
        ]));
    }
}
