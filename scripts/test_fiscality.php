<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/../app/fiscality.php';
function fc(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);echo "OK: $label\n";}
$r=['alquiler_fiscal'=>'4741.20','servicios_fiscales'=>'42.84','otros_fiscales'=>'0','gastos_propios'=>'289.80','gastos_servicios'=>'42.84','amortizacion'=>'0','reduccion'=>'50','tipo_marginal'=>'30','resultado_economico'=>'4451.40','impuesto_definitivo'=>null];
$v=fiscal_calculate($r);fc($v['net']===445140&&$v['base']===222570&&$v['estimated']===66771&&$v['after']===378369,'Servicios compensados y estimación');
$r['amortizacion']='1000';$v=fiscal_calculate($r);fc($v['estimated']===51771&&$v['economic']===445140,'Amortización no reduce caja');
$r['impuesto_definitivo']='400';$v=fiscal_calculate($r);fc($v['actual']===40000&&$v['after']===405140,'Importe definitivo sustituye estimación');
$r['amortizacion']='6000';$r['impuesto_definitivo']=null;$v=fiscal_calculate($r);fc($v['net']<0&&$v['reduction']===0&&$v['estimated']===0,'No estima ahorro por pérdidas');
$r['impuesto_definitivo']='0';fc(fiscal_calculate($r)['actual']===0,'Cero definitivo distinto de no informado');
fc(fiscal_decimal(-123)==='-1.23','Decimal negativo');
try{fiscal_rate('100.01');throw new LogicException('Porcentaje inválido aceptado');}catch(RuntimeException $e){echo "OK: límite porcentaje\n";}
