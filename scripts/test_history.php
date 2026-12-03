<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/../app/economy_history.php';
function hc(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);echo "OK: $label\n";}
$c=['id'=>1,'periodo'=>'2025-01','fecha'=>'2025-01-01','concepto'=>'Alquiler','tipo'=>'Alquiler','importe'=>'450.00','aplicado'=>'0.00','historico'=>'0.00','naturaleza'=>'REVISAR','estado_pago'=>'PAGADO','pagado_por'=>'Inquilino','recurrente_id'=>0];
$p=assisted_plan([$c],[],[],[],'2026-12-03');
$h=history_candidates([$c],[],$p,'2026-12-03');hc(count($h['candidates'])===1,'Marca antigua sin ingreso elegible');
$i=['id'=>1,'fecha'=>'2025-01-01','concepto'=>'Alquiler enero 2025','importe'=>'450.00','aplicado'=>'0.00','origen'=>'NORMAL','periodo_alquiler'=>'2025-01'];
$p=assisted_plan([$c],[$i],[],[],'2026-12-03');$h=history_candidates([$c],[$i],$p,'2026-12-03');hc(!$h['candidates']&&$p['payments'][1]['applied']===45000,'Ingreso existente tiene prioridad');
$i['concepto']='Sin asignar';$i['fecha']='2024-12-01';$i['periodo_alquiler']='2024-12';
$p=assisted_plan([$c],[$i],[],[],'2026-12-03');$h=history_candidates([$c],[$i],$p,'2026-12-03');hc(!$h['candidates']&&count($h['blocked'])===1,'Ingreso disponible bloquea reconocimiento');
$c['naturaleza']='COBRAR';$c['historico']='450.00';$t=economy_empty_totals();economy_add_charge($t,$c);
hc($t['pending']===0&&$t['applied']===0&&$t['historical']===45000,'Pago histórico reduce deuda sin simular aplicación');
hc(economy_charge_state($c)==='Pago histórico confirmado','Estado explícito');
$p=assisted_plan([$c],[$i],[],[],'2026-12-03');hc(!$p['payments'],'No se aplica un segundo pago');

hc(economy_suggest_nature('Facturas de Internet','Inquilino')==='COBRAR','Clasifica la categoría histórica de Internet');
hc(economy_payment_type('Facturas de electricidad')==='luz','Normaliza la categoría histórica de electricidad');
hc(economy_suggest_nature('Facturas de Internet','Propietario')==='REVISAR','No deduce que un suministro del propietario sea deuda');

$c=['id'=>71,'periodo'=>'2025-01','fecha'=>'2025-01-01','concepto'=>'Alquiler','tipo'=>'Alquiler','importe'=>'450.00','aplicado'=>'200.00','historico'=>'0.00','naturaleza'=>'COBRAR','estado_pago'=>'PENDIENTE','pagado_por'=>'Inquilino'];
$empty=['classification'=>[],'payments'=>[]];
$close=history_close_rows([$c],$empty,'2026-12-03');
hc($close[71]['left']===25000&&$close[71]['eligible'],'Cierre reconoce solo saldo parcial');
$plan=$empty;$plan['payments'][3]=['items'=>[71=>['amount'=>5000]]];
hc(history_close_rows([$c],$plan,'2026-12-03')[71]['left']===20000,'Cierre descuenta ingresos propuestos');
$c['naturaleza']='GASTO';hc(!history_close_rows([$c],$empty,'2026-12-03'),'No reconoce gastos como cobros');
$c['naturaleza']='COBRAR';$c['historico']='250.00';hc(!history_close_rows([$c],$empty,'2026-12-03'),'No duplica reconocimiento');
$c['historico']='0.00';$c['fecha']='2027-01-01';$c['periodo']='2027-01';hc(!history_close_rows([$c],$empty,'2026-12-03')[71]['eligible'],'No reconoce cargos futuros');
hc(history_close_ids(['3','1','3'])===[1,3],'Selección única y ordenada');
