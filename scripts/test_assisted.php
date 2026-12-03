<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/../app/economy_assisted.php';
function ac_check(bool $ok,string $label): void {if(!$ok)throw new RuntimeException('FAIL: '.$label);echo "OK: $label\n";}
$charge=static fn($id,$period,$type,$amount,$payer='Inquilino',$contract=0)=>['id'=>$id,'fecha'=>$period.'-01','periodo'=>$period,'tipo'=>$type,'concepto'=>$type,'importe'=>$amount,'aplicado'=>'0.00','naturaleza'=>'REVISAR','pagado_por'=>$payer,'recurrente_id'=>0,'contrato_id'=>$contract];
$income=static fn($id,$date,$amount,$period=null)=>['id'=>$id,'fecha'=>$date,'concepto'=>'Transferencia','importe'=>$amount,'aplicado'=>'0.00','origen'=>'NORMAL','periodo_alquiler'=>$period];
$charges=[$charge(1,'2026-11','Alquiler','450.00'),$charge(2,'2026-12','Alquiler','450.00'),$charge(3,'2026-12','Basura','4.79'),$charge(4,'2026-12','Internet','7.50')];
$incomes=[$income(1,'2026-12-03','462.30'),$income(2,'2026-10-03','450.00')];
$p=assisted_plan($charges,$incomes,[],[],'2026-12-03');
ac_check(count($p['classification'])===4,'Clasificación de alquiler y suministros');
ac_check($p['payments'][1]['applied']===46229&&$p['payments'][1]['left']===1,'Sobrante exacto de un céntimo');
ac_check(!isset($p['payments'][1]['items'][1]),'No aplica al mes anterior');
ac_check(count($p['skipped'])===1,'Ingreso sin cargos de su mes permanece disponible');
$p=assisted_plan($charges,[$income(3,'2026-10-03','450.00','2026-11')],[],[],'2026-12-03');
ac_check($p['payments'][3]['items'][1]['amount']===45000,'Respeta mensualidad explícita');
$p=assisted_plan(array_merge($charges,[$charge(5,'2026-12','Reparacion','20.00')]),$incomes,[],[],'2026-12-03');
ac_check(!isset($p['payments'][1]),'No aplica meses ambiguos');
$p=assisted_plan($charges,$incomes,[],[1=>true],'2026-12-03');
ac_check(!$p['payments'],'Respeta recibos activos');
$p=assisted_plan($charges,[$income(1,'2026-12-02','300.00'),$income(2,'2026-12-03','300.00')],[],[],'2026-12-03');
ac_check($p['payments'][1]['applied']+$p['payments'][2]['applied']===46229,'Dos ingresos no duplican deuda');
