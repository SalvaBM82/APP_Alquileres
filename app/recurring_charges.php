<?php
declare(strict_types=1);
require_once __DIR__.'/economy.php';
require_once __DIR__.'/contract_economy.php';

/**
 * Genera los cargos recurrentes que correspondan hasta el mes actual.
 * Las plantillas de inquilino sustituyen a las de su unidad cuando coinciden
 * en tipo y concepto. Nunca modifica ni elimina cargos ya existentes.
 */
function sync_recurring_charges(PDO $pdo): int {
    // Las consultas de usuarios de lectura no deben crear movimientos.
    if ((current_user()['rol'] ?? '') === 'LECTURA') return 0;
    // La creación del cargo, su clasificación y su vínculo son atómicos.
    $ownTransaction=!$pdo->inTransaction();
    if($ownTransaction)$pdo->beginTransaction();
    try {
    $billingReady=contract_economy_ready($pdo)&&contract_billing_ready($pdo)&&economy_rules_ready($pdo);
    if($billingReady){$pdo->query('SELECT id FROM inquilinos ORDER BY id FOR UPDATE')->fetchAll();}
    $templates = $pdo->query("SELECT * FROM cargos_recurrentes WHERE activo=1 ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    $byUnit = [];
    $byTenant = [];
    foreach ($templates as $template) {
        if (!empty($template['unidad_id'])) $byUnit[(int)$template['unidad_id']][] = $template;
        if (!empty($template['inquilino_id'])) $byTenant[(int)$template['inquilino_id']][] = $template;
    }

    $currentMonth = new DateTimeImmutable(date('Y-m-01'));
    // La facturación se realiza por meses completos, no por días.
    // Si falta la entrada, solo se permite generar plantillas explícitas
    // del mes actual para inquilinos activos; no se inventa deuda histórica.
    $tenantQ = $pdo->prepare("SELECT id, unidad_id, fecha_entrada, fecha_salida, alquiler_mensual FROM inquilinos
        WHERE (estado='ACTIVO' OR (fecha_entrada IS NOT NULL AND fecha_salida IS NOT NULL))
          AND (fecha_entrada IS NULL OR fecha_entrada <= ?)
          AND (fecha_salida IS NULL OR fecha_entrada IS NULL OR fecha_salida >= fecha_entrada)
          AND (fecha_entrada IS NOT NULL OR fecha_salida IS NULL OR fecha_salida >= ?)");
    $tenantQ->execute([$currentMonth->modify('last day of this month')->format('Y-m-d'), $currentMonth->format('Y-m-d')]);
    $tenants = $tenantQ->fetchAll(PDO::FETCH_ASSOC);
    if($billingReady){
        $q=$pdo->prepare('SELECT inquilino_id,desde_mes FROM contratos_facturacion WHERE desde_mes<=?');$q->execute([$currentMonth->format('Y-m')]);$managed=$q->fetchAll(PDO::FETCH_KEY_PAIR);
        $tenants=array_values(array_filter($tenants,fn($t)=>!isset($managed[$t['id']])));
        $q=$pdo->prepare("SELECT c.inquilino_id id,c.unidad_id,c.fecha_inicio fecha_entrada,c.fecha_salida,c.renta_mensual alquiler_mensual,c.id contrato_id,b.desde_mes FROM contratos c JOIN contratos_facturacion b ON b.inquilino_id=c.inquilino_id WHERE b.desde_mes<=? AND c.fecha_inicio<=? AND (c.fecha_salida IS NULL OR LEFT(c.fecha_salida,7)>=b.desde_mes) ORDER BY c.inquilino_id,c.fecha_inicio");
        $q->execute([$currentMonth->format('Y-m'),$currentMonth->modify('last day of this month')->format('Y-m-d')]);$tenants=array_merge($tenants,$q->fetchAll());
    }
    $exists = $pdo->prepare("SELECT id FROM cargos WHERE inquilino_id=? AND tipo=? AND mes=? AND (LOWER(TRIM(concepto))=LOWER(TRIM(?)) OR (recurrente_id=? AND periodo_recurrente=?)) LIMIT 1");
    $existsRent = $pdo->prepare("SELECT id FROM cargos WHERE inquilino_id=? AND tipo='Alquiler' AND mes=? LIMIT 1");
    $rentConfiguredQ = $pdo->prepare("SELECT COUNT(*) FROM cargos_recurrentes WHERE tipo='Alquiler' AND (unidad_id=? OR inquilino_id=?)");
    $excluded = $pdo->prepare('SELECT id FROM cargos_recurrentes_exclusiones WHERE inquilino_id=? AND recurrente_id=? AND periodo_recurrente=? LIMIT 1');
    $insert = $pdo->prepare("INSERT INTO cargos(fecha,tipo,concepto,inquilino_id,importe,mes,pagado_por,recurrente_id,periodo_recurrente) VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id");
    $priceForMonth = $pdo->prepare('SELECT importe FROM cargos_recurrentes_precios WHERE recurrente_id=? AND fecha_efecto<=? ORDER BY fecha_efecto DESC,id DESC LIMIT 1');
    $created = 0;
    $rules=economy_template_rules($pdo);
    $classify=($rules||$billingReady)?$pdo->prepare('INSERT INTO cargos_clasificacion(cargo_id,naturaleza,usuario_id) VALUES(?,?,?)'):null;
    $linkContract=$billingReady?$pdo->prepare('INSERT INTO contrato_cargos(cargo_id,contrato_id,usuario_id) VALUES(?,?,?)'):null;

    foreach ($tenants as $tenant) {
        $tenantId = (int)$tenant['id'];$contractId=(int)($tenant['contrato_id']??0);
        $unitId = (int)($tenant['unidad_id'] ?? 0);
        $tenantTemplates = $byTenant[$tenantId] ?? [];
        $unitTemplates = $byUnit[$unitId] ?? [];

        // Una plantilla del inquilino sustituye la plantilla de unidad equivalente.
        $tenantKeys = [];
        foreach ($tenantTemplates as $template) {
            $tenantKeys[strtoupper($template['tipo']).'|'.strtolower(trim($template['concepto']))] = true;
        }
        $effective = $tenantTemplates;
        foreach ($unitTemplates as $template) {
            $key = strtoupper($template['tipo']).'|'.strtolower(trim($template['concepto']));
            if (!isset($tenantKeys[$key])) $effective[] = $template;
        }

        // Compatibilidad: si no se ha configurado una plantilla de alquiler,
        // el campo de alquiler mensual del inquilino sigue generando el alquiler.
        $rentConfiguredQ->execute([$unitId, $tenantId]);
        $hasRentConfiguration = (int)$rentConfiguredQ->fetchColumn() > 0;
        if($contractId)$effective=array_values(array_filter($effective,fn($t)=>$t['tipo']!=='Alquiler'));
        if (($contractId||!$hasRentConfiguration) && !empty($tenant['fecha_entrada']) && (float)$tenant['alquiler_mensual'] > 0) {
            $effective[] = [
                'id' => 0, 'tipo' => 'Alquiler', 'concepto' => 'Alquiler mensual',
                'importe' => (float)$tenant['alquiler_mensual'], 'periodicidad' => 'MENSUAL',
                'fecha_inicio' => $tenant['fecha_entrada'], 'fecha_fin' => null,
                'pagado_por' => 'Inquilino'
            ];
        }

        $tenantStart = !empty($tenant['fecha_entrada'])
            ? new DateTimeImmutable(substr($tenant['fecha_entrada'], 0, 7).'-01')
            : $currentMonth;
        if($contractId){$cutover=new DateTimeImmutable($tenant['desde_mes'].'-01');if($cutover>$tenantStart)$tenantStart=$cutover;}
        $limit = $currentMonth;
        if (!empty($tenant['fecha_salida'])) {
            $exitMonth = new DateTimeImmutable(substr($tenant['fecha_salida'], 0, 7).'-01');
            if ($exitMonth < $limit) $limit = $exitMonth;
        }

        foreach ($effective as $template) {
            $templateStart = new DateTimeImmutable(substr($template['fecha_inicio'], 0, 7).'-01');
            $anchor = $templateStart > $tenantStart ? $templateStart : $tenantStart;
            $templateEnd = $limit;
            if (!empty($template['fecha_fin'])) {
                $endMonth = new DateTimeImmutable(substr($template['fecha_fin'], 0, 7).'-01');
                if ($endMonth < $templateEnd) $templateEnd = $endMonth;
            }
            if ($anchor > $templateEnd) continue;

            $step = match ($template['periodicidad']) {
                'TRIMESTRAL' => 3,
                'ANUAL' => 12,
                default => 1
            };
            $anchorIndex = ((int)$templateStart->format('Y')) * 12 + (int)$templateStart->format('n') - 1;
            $cursorIndex = ((int)$anchor->format('Y')) * 12 + (int)$anchor->format('n') - 1;
            $offset = max(0, $cursorIndex - $anchorIndex);
            $remainder = $offset % $step;
            if ($remainder !== 0) $anchor = $anchor->modify('+'.($step - $remainder).' months');

            for ($month = $anchor; $month <= $templateEnd; $month = $month->modify('+'.$step.' months')) {
                $monthKey = $month->format('Y-m');
                $excluded->execute([$tenantId, (int)$template['id'], $monthKey]);
                if ($excluded->fetchColumn()) continue;
                // Un alquiler ya registrado para ese mes prevalece sobre una nueva plantilla.
                if ($template['tipo'] === 'Alquiler') {
                    $existsRent->execute([$tenantId, $monthKey]);
                    if ($existsRent->fetchColumn()) continue;
                } else {
                    $exists->execute([$tenantId, $template['tipo'], $monthKey, $template['concepto'], (int)$template['id'], $monthKey]);
                    if ($exists->fetchColumn()) continue;
                }

                // El precio se obtiene del historial vigente en el mes del cargo.
                $amount = (float)$template['importe'];
                if ((int)$template['id'] > 0) {
                    $priceForMonth->execute([(int)$template['id'], $monthKey.'-01']);
                    $historicalPrice = $priceForMonth->fetchColumn();
                    if ($historicalPrice !== false) $amount = (float)$historicalPrice;
                }
                // El concepto identifica claramente el mes al que pertenece el cargo.
                $monthNames = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
                $monthLabel = $monthNames[(int)$month->format('n') - 1].' '.$month->format('Y');
                $baseConcept = $template['id'] === 0 ? 'Alquiler mensual' : trim((string)$template['concepto']);
                $concept = $baseConcept.' '.$monthLabel;
                $insert->execute([
                    $month->format('Y-m-01'), $template['tipo'], $concept, $tenantId,
                    $amount, $monthKey, $template['pagado_por'],
                    (int)$template['id'], $monthKey
                ]);
                $inserted=$insert->rowCount();
                if($inserted===1){
                    $cargoId=(int)$pdo->lastInsertId();$actor=(int)(current_user()['id']??0);
                    $nature=$contractId&&$template['tipo']==='Alquiler'?'COBRAR':($rules[(int)$template['id']]??null);
                    if($classify&&$nature)$classify->execute([$cargoId,$nature,$actor]);
                    if($contractId)$linkContract->execute([$cargoId,$contractId,$actor]);
                }
                $created += $inserted;
            }
        }
    }
    if($ownTransaction)$pdo->commit();
    return $created;
    }catch(Throwable $e){if($ownTransaction&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
}
