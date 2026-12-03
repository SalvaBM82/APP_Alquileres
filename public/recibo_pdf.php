<?php
require __DIR__.'/../app/bootstrap.php';require_login();require_once __DIR__.'/../app/receipts.php';
if(!management_ready($pdo)){http_response_code(404);exit;}
try{$r=management_row($pdo,'recibos',(int)($_GET['id']??0));$pdf=receipt_pdf($r);}catch(Throwable $e){http_response_code(404);exit('Recibo no disponible.');}
header('Content-Type: application/pdf');header('Cache-Control: no-store, private');header('Content-Disposition: attachment; filename="recibo_'.(int)$r['id'].'.pdf"');header('Content-Length: '.strlen($pdf));echo $pdf;exit;
