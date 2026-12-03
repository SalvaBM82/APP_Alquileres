<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/../app/economy.php';
require_once __DIR__.'/../app/economy_properties.php';
function prop_check(bool $ok,string $label): void {if(!$ok)throw new RuntimeException('FAIL: '.$label);echo "OK: $label\n";}
$a=['key'=>'contract:1','contract'=>1,'location'=>1,'unit'=>1,'label'=>'A','kind'=>'contract'];
$b=['key'=>'contract:2','contract'=>2,'location'=>1,'unit'=>1,'label'=>'A','kind'=>'contract'];
$c=['key'=>'contract:3','contract'=>3,'location'=>2,'unit'=>2,'label'=>'B','kind'=>'contract'];
$unknown=['key'=>'unknown','contract'=>0,'location'=>0,'unit'=>0,'label'=>'Sin inmueble confirmado','kind'=>'unknown'];
$charge=static fn(array $p,string $amount,string $applied,string $nature='COBRAR')=>['property'=>$p,'periodo'=>'2026-12','importe'=>$amount,'aplicado'=>$applied,'naturaleza'=>$nature];
$portion=static fn(array $p,string $amount,string $applied)=>['property'=>$p,'fecha'=>'2026-12-03','importe'=>$amount,'aplicado'=>$applied,'origen'=>'NORMAL'];
$scope=['charges'=>[$charge($a,'450.00','300.00'),$charge($b,'100.00','100.00'),$charge($c,'150.00','100.00'),$charge($unknown,'12.29','0.00','REVISAR')],'portions'=>[$portion($a,'300.00','300.00'),$portion($b,'100.00','100.00'),$portion($c,'100.00','100.00'),$portion($unknown,'50.00','0.00')]];
$groups=economy_property_totals($scope,'2026-12','2026-12');
$roll=economy_property_rollup($groups,'location',[1=>'A',2=>'B']);
prop_check(count($groups)===4,'Contratos y movimientos sin inmueble separados');
prop_check(economy_cash_totals($roll[1]['incomes'])['cash']===40000,'Consolidación de dos contratos de la misma ubicación');
prop_check($roll[1]['totals']['pending']===15000,'Deuda pendiente consolidada');
prop_check(economy_cash_totals($roll[2]['incomes'])['cash']===10000,'Otra ubicación independiente');
prop_check(economy_cash_totals($roll[0]['incomes'])['cash']===5000,'Sobrante no atribuido');
prop_check($roll[0]['totals']['review_amount']===1229,'Cargos sin revisar visibles');
prop_check(array_sum(array_map(fn($g)=>economy_cash_totals($g['incomes'])['cash'],$roll))===55000,'Importe total conservado');
prop_check(count(economy_property_totals($scope,'2026-12','2026-12',1))===2,'Filtro por inmueble');
prop_check(count(economy_property_totals($scope,'2026-12','2026-12',0,0,3))===1,'Filtro por contrato');
prop_check(count(economy_property_totals($scope,'2026-11','2026-11'))===0,'Filtro temporal');
