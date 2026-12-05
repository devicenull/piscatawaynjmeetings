<?php
// Self-check for RedevelopmentStudy::parsePlanCover (no DB needed): php scripts/test_parse_redevelopment_plan.php
require_once(__DIR__.'/../classes/BaseDBObject.php');
require_once(__DIR__.'/../classes/RedevelopmentStudy.php');

$p = RedevelopmentStudy::parsePlanCover("30 Knightsbridge Road\nRedevelopment Plan\nBlock 6201 Lot 4.02\nPiscataway Township, Middlesex County, New Jersey\nAugust 10, 2026\nPrepared By:\n");
assert($p['title'] == '30 Knightsbridge Road Redevelopment Plan');
assert($p['date'] == '2026-08-10');
assert($p['lots'] == [['block' => '6201', 'lot' => '4.02', 'street_address' => '30 Knightsbridge Road']]);

$p = RedevelopmentStudy::parsePlanCover("  South Second Street\nRedevelopment Plan\n1791 South Second Street (Block 201 Lot 1.01)\nand\n1776 South Second Street (Block 202 Lot 42.02)\nPiscataway Township\nOctober 7, 2026\n");
assert($p['title'] == 'South Second Street Redevelopment Plan');
assert($p['date'] == '2026-10-07');
assert($p['lots'] == [
	['block' => '201', 'lot' => '1.01', 'street_address' => '1791 South Second Street'],
	['block' => '202', 'lot' => '42.02', 'street_address' => '1776 South Second Street'],
]);

$p = RedevelopmentStudy::parsePlanCover("Some scanned junk\n");
assert($p['title'] === null && $p['date'] === null && $p['lots'] == []);
echo "ok\n";
