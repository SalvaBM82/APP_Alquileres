<?php
declare(strict_types=1);
/** Iconos lineales locales; no dependen de fuentes ni bibliotecas externas. */
function app_icon(string $name): string {
    $paths=[
      'dashboard'=>'<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/>',
      'ubicaciones'=>'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h1m6 0h1M8 11h1m6 0h1M8 15h1m6 0h1M10 21v-3h4v3"/>',
      'inquilinos'=>'<circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6m5 9v-2a5 5 0 0 0-3-4"/>',
      'contratos'=>'<path d="M6 3h8l5 5v13H5V3h1m8 0v6h5M8 13h8m-8 4h6"/>',
      'propietarios'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
      'documentos'=>'<path d="M3 6a2 2 0 0 1 2-2h5l2 3h7a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/>',
      'incidencias'=>'<path d="M15 4a6 6 0 0 0-7 8L3 17a3 3 0 0 0 4 4l5-5a6 6 0 0 0 8-7l-4 4-4-4 4-4Z"/>',
      'cobros'=>'<rect x="3" y="5" width="18" height="14" rx="3"/><path d="M3 10h18M7 15h4"/>',
      'recurrentes'=>'<path d="M4 11V8a3 3 0 0 1 3-3h13m-4-4 4 4-4 4M20 13v3a3 3 0 0 1-3 3H4m4-4-4 4 4 4"/>',
      'cargos'=>'<rect x="5" y="5" width="14" height="16" rx="2"/><rect x="8" y="3" width="8" height="4" rx="1"/><path d="M9 11h6m-6 4h6"/>',
      'gastos'=>'<path d="M5 3l2 2 2-2 3 2 3-2 2 2 2-2v18l-2-2-2 2-3-2-3 2-2-2-2 2ZM9 10h6m-6 4h6"/>',
      'ingresos'=>'<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="3"/><path d="M6 9h1m10 6h1"/>',
      'importar_banco'=>'<path d="m3 9 9-6 9 6H3Zm2 11h14M7 11v6m5-6v6m5-6v6M3 21h18"/>',
      'fianzas'=>'<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/>',
      'devoluciones'=>'<path d="m9 6-5 5 5 5M4 11h10a6 6 0 0 1 6 6v3"/>',
      'recibos'=>'<path d="M6 3h12v18l-3-2-3 2-3-2-3 2ZM9 8h6m-6 4h6m-6 4h3"/>',
      'rentabilidad'=>'<path d="M3 3v18h18M6 15l5-5 4 3 6-7m-5 0h5v5"/>',
      'estadisticas'=>'<path d="M3 3v18h18M7 17v-5m5 5V7m5 10v-8"/>',
      'calendario'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m-13 4h2m4 0h2m-8 3h2"/>',
      'auditoria'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
      'configuracion'=>'<path d="m10 3-.5 3-2 .9-2.7-1.4-2 3.4 2.2 2v2.2l-2.2 2 2 3.4 2.7-1.4 2 .9.5 3h4l.5-3 2-.9 2.7 1.4 2-3.4-2.2-2v-2.2l2.2-2-2-3.4-2.7 1.4-2-.9-.5-3Z"/><circle cx="12" cy="12" r="3"/>',
      'ayuda'=>'<circle cx="12" cy="12" r="9"/><path d="M9 9a3 3 0 1 1 5 2c-2 1-2 2-2 3m0 3h.01"/>',
      'bell'=>'<path d="M5 17h14l-2-3V9a5 5 0 0 0-10 0v5Zm5 3a2 2 0 0 0 4 0"/>',
      'logout'=>'<path d="M10 4H4v16h6m4-12 4 4-4 4m4-4H9"/>',
      'collapse'=>'<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16m7-12-4 4 4 4"/>',
      'clock'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l4 2"/>',
      'check'=>'<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
      'alert'=>'<path d="M12 3 2 20h20Z M12 9v5m0 3h.01"/>',
      'plus'=>'<path d="M12 5v14M5 12h14"/>',
      'download'=>'<path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/>',
      'edit'=>'<path d="m14 5 5 5M4 20l5-1L21 7l-4-4L5 15Z"/>',
      'search'=>'<circle cx="10" cy="10" r="6"/><path d="m15 15 5 5"/>',
      'close'=>'<path d="m6 6 12 12M18 6 6 18"/>',
      'save'=>'<path d="M4 3h13l4 4v14H3V3Zm3 0v7h10V3M7 21v-7h10v7"/>',
      'trash'=>'<path d="M3 6h18M9 6V3h6v3m4 0-1 15H6L5 6m5 4v7m4-7v7"/>',
      'eye'=>'<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
    ];
    return '<svg class="app-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.($paths[$name]??$paths['contratos']).'</svg>';
}
