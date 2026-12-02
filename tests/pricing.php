<?php
/** Run: php tests/pricing.php */
define('_JEXEC', 1);
require __DIR__ . '/../administrator/src/Helper/PricingHelper.php';
use DnbookingNamespace\Component\Dnbooking\Administrator\Helper\PricingHelper as P;

class Params {
    public function __construct(public array $values) {}
    public function get($key, $default = null) { return $this->values[$key] ?? $default; }
}
function same($actual, $expected, $message) {
    if ($actual !== $expected) { throw new RuntimeException($message . ': ' . json_encode([$actual, $expected])); }
}
$params = new Params(['packagepriceregular' => 25, 'packagepricecustom' => 30,
    'admissionpriceregular' => 8, 'admissionpricecustom' => 10]);
$room = ['priceregular' => 40, 'pricecustom' => 60];
$infos = ['visitorsPackage' => 15, 'visitors' => 2];
same(P::calculate($infos, $room, 12.5, false, $params)['total'], 443.5, 'daily');
same(P::calculate($infos, $room, 12.5, true, $params)['total'], 542.5, 'holiday');
$params->values['packagepricingmode'] = 'tiered';
$params->values['packagepricetiers'] = [(object)['persons' => 20, 'price' => '19,50'],
    (object)['persons' => 1, 'price' => '25'], (object)['persons' => 10, 'price' => '22']];
foreach ([0=>0.0, 1=>25.0, 9=>225.0, 10=>220.0, 15=>330.0, 19=>418.0, 20=>390.0, 100=>1950.0] as $n=>$total) {
    same(P::calculate(['visitorsPackage'=>$n], [], 0, false, $params)['package_total'], $total, 'threshold ' . $n);
}
$normal = P::calculate($infos, $room, 12.5, false, $params);
$holiday = P::calculate($infos, $room, 12.5, true, $params);
same($normal['total'], 398.5, 'tier total');
same($holiday['package_total'], 330.0, 'holiday package independent');
same($holiday['total'], 422.5, 'holiday room and admission retained');
same(P::calculate(json_encode($infos), $room, 12.5, true, $params, true)['total'], 542.5, 'legacy uses daily');
foreach ([[], [['persons'=>10,'price'=>20]], [['persons'=>1,'price'=>-1]],
    [['persons'=>1,'price'=>20],['persons'=>1,'price'=>18]], [['persons'=>1.5,'price'=>20]],
    [['persons'=>1,'price'=>'x']], [['persons'=>1,'price'=>'1.234']], [['persons'=>0,'price'=>5]]] as $rows) {
    try { P::tiers($rows); throw new RuntimeException('Invalid tier accepted'); }
    catch (InvalidArgumentException $expected) {}
}
$item = ['id'=>10,'room_id'=>2,'reservation_date'=>'2026-12-10 12:00:00', 'additional_info'=>$infos,
    'extras_ids'=>[['extra_id'=>2,'extra_count'=>3],['extra_id'=>1,'extra_count'=>1]]];
$item['additional_info']['_pricing'] = $holiday;
same(P::snapshot($item), $holiday, 'stored snapshot');
same(P::snapshot(array_merge($item,['id'=>0])), null, 'preview ignores posted snapshot');
$other = $item; $other['additional_info'] = json_encode($other['additional_info']);
$other['extras_ids'] = array_reverse($other['extras_ids']); $other['discount'] = 5; $other['published'] = 4;
same(P::fingerprint($other), P::fingerprint($item), 'metadata and ordering retain prices');
foreach (['room_id'=>3,'reservation_date'=>'2026-12-11 12:00:00','extras_ids'=>[]] as $key=>$value) {
    $other = $item; $other[$key]=$value;
    same(P::fingerprint($other) === P::fingerprint($item), false, 'input change ' . $key);
}
$other=$item; $other['additional_info']['visitorsPackage']=20;
same(P::fingerprint($other) === P::fingerprint($item), false, 'guest change');
$params->values['packagepricetiers'] = [['persons'=>1,'price'=>999]];
same(P::snapshot($item)['total'], 422.5, 'snapshot survives changed tiers');
echo "Pricing checks passed\n";
