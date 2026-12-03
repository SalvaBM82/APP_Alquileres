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

$nov=[$charge(10,'2026-11','Alquiler','450.00'),$charge(11,'2026-11','Basura','4.79'),$charge(12,'2026-11','Internet','7.50')];
$rent=$income(20,'2026-10-21','450.00','2026-10');$rent['concepto']='Alquiler noviembre 2026';
$utilities=$income(21,'2026-12-02','12.30');$utilities['concepto']='Basura e internet de noviembre de 2026';
$p=assisted_plan($nov,[$rent,$utilities],[],[],'2026-12-03');
ac_check($p['payments'][20]['period']==='2026-11'&&$p['payments'][20]['conflict'],'Detecta mensualidad del concepto y señala discrepancia');
ac_check($p['payments'][20]['applied']===45000&&$p['payments'][21]['applied']===1229&&$p['payments'][21]['left']===1,'Noviembre: alquiler y suministros, sin perder el céntimo');
ac_check(!isset($p['payments'][20]['items'][11])&&!isset($p['payments'][21]['items'][10]),'No mezcla conceptos');
$rent['concepto']='Alquiler noviembre y diciembre 2026';
$p=assisted_plan($nov,[$rent],[],[],'2026-12-03');ac_check(!$p['payments'],'No adivina entre dos meses');
$rent['concepto']='Alquiler noviembre 2026';$rent['aplicado']='10.00';
$p=assisted_plan($nov,[$rent],[],[],'2026-12-03');ac_check(!$p['payments'],'No corrige una discrepancia con aplicaciones previas');
$c=$nov[0];$c['naturaleza']='COBRAR';$c['estado_pago']='PAGADO';ac_check(economy_charge_state($c)==='Sin conciliar (marcado pagado)','Marca antigua no equivale a dinero aplicado');
$c['aplicado']='225.00';ac_check(economy_charge_state($c)==='Parcial','Pago parcial');
$c['aplicado']='450.00';ac_check(economy_charge_state($c)==='Pagado','Pago completo');

$p=assisted_plan($charges,$incomes,[],[],'2026-12-03');
$scoped=assisted_scope($p,2026,11,false);
ac_check(count($scoped['classification'])===1&&!$scoped['payments'],'Revisión de noviembre no confirma diciembre');
ac_check(assisted_scope($p,2026,11,true)===$p,'Historial completo solo cuando se solicita');
