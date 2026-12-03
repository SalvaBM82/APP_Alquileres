<?php
declare(strict_types=1);

/** Los estados históricos de cargo no equivalen a dinero recibido. */
function economy_ready(PDO $pdo): bool {
    static $ready=null;
    if($ready===null) $ready=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('cargos_clasificacion','ingresos_aplicaciones')")->fetchColumn()===2;
    return $ready;
}
function economy_cents($value): int {
    $s=trim((string)$value);
    if(!preg_match('/^\d{1,8}(?:[.,]\d{1,2})?$/D',$s)) throw new RuntimeException('Introduce un importe válido con un máximo de dos decimales.');
    $parts=explode('.',str_replace(',','.',$s));
    return (int)$parts[0]*100+(int)str_pad($parts[1]??'',2,'0');
}
function economy_decimal(int $c): string {return sprintf('%d.%02d',intdiv($c,100),$c%100);}
function economy_lock_tenant(PDO $pdo,int $id): void {
    $q=$pdo->prepare('SELECT id FROM inquilinos WHERE id=? FOR UPDATE');
    $q->execute([$id]);if(!$q->fetchColumn())throw new RuntimeException('Inquilino no encontrado.');
}
function economy_lock_record(PDO $pdo,string $table,int $id): void {
    if(!in_array($table,['cargos','ingresos'],true))throw new LogicException('Tabla no válida.');
    $q=$pdo->prepare("SELECT id FROM $table WHERE id=? FOR UPDATE");$q->execute([$id]);
    if(!$q->fetchColumn())throw new RuntimeException('Movimiento no encontrado.');
}
function economy_assert_unallocated(PDO $pdo,string $table,int $id): void {
    if(!economy_ready($pdo)||!$id)return;
    economy_lock_record($pdo,$table,$id);
    $column=$table==='cargos'?'cargo_id':'ingreso_id';
    $q=$pdo->prepare("SELECT id FROM ingresos_aplicaciones WHERE $column=? LIMIT 1 FOR UPDATE");
    $q->execute([$id]);if($q->fetchColumn())throw new RuntimeException('El movimiento tiene cobros conciliados. Desvincúlalos primero en Control de cobros.');
}
function economy_charge_sql(): string {
    return "SELECT c.*,COALESCE(k.naturaleza,'REVISAR') naturaleza,COALESCE(a.total,0) aplicado,COALESCE(NULLIF(c.mes,''),DATE_FORMAT(c.fecha,'%Y-%m')) periodo FROM cargos c LEFT JOIN cargos_clasificacion k ON k.cargo_id=c.id LEFT JOIN (SELECT cargo_id,SUM(importe) total FROM ingresos_aplicaciones GROUP BY cargo_id)a ON a.cargo_id=c.id";
}
function economy_income_sql(): string {
    return "SELECT i.*,COALESCE(a.total,0) aplicado FROM ingresos i LEFT JOIN (SELECT ingreso_id,SUM(importe) total FROM ingresos_aplicaciones GROUP BY ingreso_id)a ON a.ingreso_id=i.id";
}
function economy_classify(PDO $pdo,int $tenant,array $ids,string $nature,int $user): void {
    if(!in_array($nature,['COBRAR','GASTO','REVISAR'],true)||!$ids)throw new RuntimeException('Selecciona cargos y una clasificación.');
    $q=$pdo->prepare('SELECT inquilino_id FROM cargos WHERE id=? FOR UPDATE');
    $check=$pdo->prepare('SELECT id FROM ingresos_aplicaciones WHERE cargo_id=? LIMIT 1 FOR UPDATE');
    foreach(array_unique(array_map('intval',$ids)) as $id){
        $q->execute([$id]);if((int)$q->fetchColumn()!==$tenant)throw new RuntimeException('Cargo ajeno al inquilino seleccionado.');
        $check->execute([$id]);
        if($check->fetchColumn()&&$nature!=='COBRAR')throw new RuntimeException('Desvincula los cobros antes de reclasificar este cargo.');
        if($nature==='REVISAR')$pdo->prepare('DELETE FROM cargos_clasificacion WHERE cargo_id=?')->execute([$id]);
        else $pdo->prepare('INSERT INTO cargos_clasificacion(cargo_id,naturaleza,usuario_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE naturaleza=VALUES(naturaleza),usuario_id=VALUES(usuario_id)')->execute([$id,$nature,$user]);
    }
}
function economy_apply(PDO $pdo,int $tenant,int $income,array $amounts,int $user): void {
    $q=$pdo->prepare("SELECT * FROM ingresos WHERE id=? AND inquilino_id=? AND origen IN ('NORMAL','COMPENSACION_DEUDA') FOR UPDATE");
    $q->execute([$income,$tenant]);$i=$q->fetch();if(!$i)throw new RuntimeException('Ingreso no válido para conciliación.');
    $sumI=$pdo->prepare('SELECT COALESCE(SUM(importe),0) FROM ingresos_aplicaciones WHERE ingreso_id=?');
    $sumI->execute([$income]);$available=economy_cents($i['importe'])-economy_cents($sumI->fetchColumn());
    $chargeQ=$pdo->prepare("SELECT c.importe,k.naturaleza FROM cargos c LEFT JOIN cargos_clasificacion k ON k.cargo_id=c.id WHERE c.id=? AND c.inquilino_id=? FOR UPDATE");
    $sumC=$pdo->prepare('SELECT COALESCE(SUM(importe),0) FROM ingresos_aplicaciones WHERE cargo_id=?');
    $insert=$pdo->prepare('INSERT INTO ingresos_aplicaciones(ingreso_id,cargo_id,importe,usuario_id) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE importe=importe+VALUES(importe),usuario_id=VALUES(usuario_id)');
    foreach($amounts as $id=>$cents){
        $id=(int)$id;if($cents<=0)continue;
        if($cents>$available)throw new RuntimeException('Las aplicaciones superan el importe disponible del cobro.');
        $chargeQ->execute([$id,$tenant]);$c=$chargeQ->fetch();
        if(!$c||$c['naturaleza']!=='COBRAR')throw new RuntimeException('Solo se pueden conciliar cargos clasificados como deuda del mismo inquilino.');
        $sumC->execute([$id]);$due=economy_cents($c['importe'])-economy_cents($sumC->fetchColumn());
        if($cents>$due)throw new RuntimeException('El importe supera la deuda pendiente del cargo.');
        $insert->execute([$income,$id,economy_decimal($cents),$user]);$available-=$cents;
    }
}
function economy_legacy_liquidation_guard(PDO $pdo,int $tenant): void {
    if(!economy_ready($pdo))return;
    $q=$pdo->prepare("SELECT COUNT(*) FROM cargos c JOIN cargos_clasificacion k ON k.cargo_id=c.id WHERE c.inquilino_id=?");
    $q->execute([$tenant]);if((int)$q->fetchColumn()>0)throw new RuntimeException('Este inquilino usa la nueva conciliación. La liquidación de fianza anterior no es compatible con los saldos conciliados; utiliza la próxima revisión de fianzas antes de liquidar.');
}
