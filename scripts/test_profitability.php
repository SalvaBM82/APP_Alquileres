<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/../app/profitability.php';
function pc(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);echo "OK: $label\n";}
$p=['key'=>'contract:1','contract'=>1,'location'=>1,'unit'=>1,'label'=>'A','kind'=>'contract'];
$i=['origen'=>'NORMAL','fecha'=>'2026-12-02','concepto'=>'Alquiler y basura','importe'=>'462.30','aplicado'=>'462.29'];
$c=[1=>['tipo'=>'Alquiler','concepto'=>'Alquiler','naturaleza'=>'COBRAR','property'=>$p],2=>['tipo'=>'Basura','concepto'=>'Basura','naturaleza'=>'COBRAR','property'=>$p]];
$links=[['cargo_id'=>1,'importe'=>'450.00'],['cargo_id'=>2,'importe'=>'12.29']];
$portions=[['importe'=>'462.29','aplicado'=>'462.29','property'=>$p],['importe'=>'0.01','aplicado'=>'0.00','property'=>profit_unknown()]];
$events=profit_income_events($i,$links,$c,$portions);
$t=profit_report($events,2026,12,0)['total'];
pc($t['rent']===45000&&$t['service']===1229&&$t['other']===1,'Split and preserve cent');
pc(profit_results($t)['income']===46230,'Income conservation');
pc(profit_report($events,2026,12,1)['total']['other']===0,'Unknown excluded from property filter');
$i['concepto']='Basura noviembre 2026';$i['importe']='4.79';$i['aplicado']='0.00';
$t=profit_report(profit_income_events($i,[],[],[]),2026,12,0)['total'];
pc($t['service']===479&&$t['service_concept']===479,'Explicit unallocated service provisional');
$i['concepto']='Alquiler y luz';$t=profit_report(profit_income_events($i,[],[],[]),2026,12,0)['total'];pc($t['other']===479,'Mixed stays separate');
$i['origen']='COMPENSACION_DEUDA';pc(!profit_income_events($i,[],[],[]),'Deposit excluded');
$c=['fecha'=>'2026-12-01','tipo'=>'Internet','concepto'=>'Factura de internet','naturaleza'=>'GASTO','importe'=>'7.50','property'=>$p];
$t=profit_report(profit_expense_events($c,false),2026,12,0)['total'];pc($t['service_registered']===750&&$t['service_paid']===0,'Unpaid service cost distinct');
$c['naturaleza']='COBRAR';pc(!profit_expense_events($c,true),'Recharged debt not expense');
$t=profit_empty();$t['rent']=45000;$t['service']=1229;$t['own_registered']=6000;$t['service_registered']=1229;
$v=profit_results($t);pc($v['rent_result']===39000&&$v['service_result']===0&&$v['total']===39000,'Rental profit excludes service receipts');
