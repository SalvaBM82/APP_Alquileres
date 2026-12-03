# APP Alquileres

Aplicación independiente PHP + MySQL/MariaDB basada en el documento funcional **Manual-Alquiler-Manager.pdf**. WAMP es un entorno de desarrollo opcional; el despliegue objetivo es un servidor web PHP + MySQL/MariaDB.

## Instalación en WAMP
1. Copia el repositorio en `C:\\wamp64\\www\\APP-Alquileres`.
2. En phpMyAdmin importa `database.sql`. Si ya tenías la aplicación instalada, descarga primero una copia desde Backups y vuelve a importar este archivo: crea las tablas de ubicaciones/unidades y asigna los inquilinos existentes a una ubicación inicial, sin borrar los movimientos ni las cuentas.
3. Revisa `config/config.php` (base de datos `app_alquileres`; en WAMP local el usuario predeterminado es `root` y la contraseña está vacía).
4. Abre `http://localhost/APP-Alquileres/public/setup.php`, crea el administrador con una contraseña propia de al menos 8 caracteres.
5. Elimina `public/setup.php` inmediatamente después de crear el administrador.
6. Entra en `http://localhost/APP-Alquileres/public/login.php`.

## Módulos incluidos
- **Ubicaciones e inmuebles:** gestiona varias ubicaciones; cada una puede ser una vivienda independiente o un edificio con múltiples viviendas, habitaciones o locales. Cada ubicación contiene unidades y conserva su propio historial. Las viviendas independientes crean automáticamente una unidad principal.
- **Inquilinos:** alta, edición, borrado cuando no hay movimientos asociados, activos primero, asignación obligatoria a una unidad, filtro global por ubicación e inquilino, estado, notas, fechas, alquiler mensual, opción para crear fianza automáticamente y PDF individual con ubicación, unidad, cargos, ingresos, balance y fianzas.
- **Cargos:** alta, edición y borrado; categoría, concepto, inquilino, importe, mes y pagado por; total a cobrar.
- **Ingresos:** alta, edición y borrado de ingresos manuales; método y total cobrado. Los ingresos contables generados al liquidar fianzas se protegen frente al borrado manual.
- **Fianzas y daños:** alta, edición, borrado antes de liquidar, motivo, importe de daños y detalle; botón de liquidación que calcula deuda, retención, devolución y crea ingresos de compensación/daños.
- **Dashboard:** KPIs financieros y balances con ámbito global o por ubicación/inquilino, detalle de ubicación y unidad, cargos por tipo y enlaces a ficha individual.
- **Estadísticas:** filtros por ubicación, inquilino, año y rango de fechas; cargos, ingresos, balance, porcentaje de cobro, desglose por tipo/método, evolución mensual y resumen anual.
- **Usuarios y autenticación:** roles ADMIN, GESTOR y LECTURA; contraseñas cifradas, sesiones y protección CSRF.
- **Configuración:** para administradores; permite editar nombre, título de pestaña, texto descriptivo y color principal. El título y el color se aplican en las páginas de la aplicación. Incluye acceso a Backups y una estructura preparada para ampliar preferencias.
- **Identidad visual:** logo SVG y favicon propios en `public/assets/`.
- **Backups:** crear y descargar copias SQL, listar, borrar, subir y restaurar con confirmación explícita. El módulo utiliza los clientes MySQL/MariaDB del sistema, con detección multiplataforma y rutas configurables.
- **Interfaz adaptable** a escritorio y móvil, pendiente de pruebas con dispositivos reales.

## Manual de ayuda
- El manual completo está disponible desde la aplicación en `public/ayuda.php` (enlace «Ayuda y manual» del menú).
- **Mantenimiento obligatorio:** cuando se añada, retire o cambie una función, actualizar en el mismo cambio `public/ayuda.php` con los pasos y ejemplos correctos. Si afecta a la instalación, permisos, estructura de datos o backups, actualizar también este README y `database.sql` cuando corresponda.

## Seguridad y generación de cargos
- LECTURA no puede realizar operaciones POST ni generar cargos recurrentes al navegar. La gestión de usuarios es exclusiva de ADMIN.
- Se vuelve a comprobar el rol y estado de la cuenta en cada acceso autenticado. Las sesiones usan cookies HttpOnly, SameSite=Lax y Secure cuando hay HTTPS.
- Apache 2.4: app, config y backups incluyen reglas para impedir acceso HTTP directo. Comprueba que AllowOverride permite aplicarlas; siempre que sea posible publica únicamente public/ como raíz web. No subas copias SQL a GitHub.
- Los inquilinos inactivos sin fecha de salida no generan nuevos cargos. Registra la fecha de salida real para conservar la generación histórica hasta ese mes. La facturación se calcula por meses completos, incluyendo el mes de entrada y salida. Si falta la entrada de un inquilino activo, solo se generan cargos de plantillas explícitas correspondientes al mes actual; indica la fecha real para recuperar meses anteriores. No se alteran movimientos existentes.
- Cargos recurrentes incluye «Generar cargos pendientes» para ADMIN/GESTOR y «Ver todos los cargos» para abrir la lista sin filtros previos. Las plantillas se crean y editan en una ventana emergente. Las nuevas plantillas tienen duración indefinida por defecto (se guarda fecha_fin=NULL); únicamente los servicios temporales requieren fecha final válida. Las fechas finales existentes se conservan hasta que un gestor o administrador las cambie. El listado diferencia plantillas activas, programadas, finalizadas y desactivadas.
- La generación de cargos sigue ejecutándose con gestores y administradores. Esta actualización no modifica el esquema ni el criterio de contabilización de los saldos existentes.

## Actualización: conciliación de cobros
- Haz una copia de seguridad antes de actualizar. En instalaciones existentes importa únicamente `migrations/20261203_conciliacion.sql` en la base activa desde phpMyAdmin; las instalaciones nuevas incluyen las tablas en database.sql.
- Abre Control de cobros. Clasifica los cargos como deuda del inquilino o gasto del propietario. Los movimientos antiguos no se asignan automáticamente y conservan sus importes y estados manuales.
- Puedes registrar cobros nuevos, aplicar ingresos existentes a varios cargos, registrar pagos parciales y retirar aplicaciones. Las cantidades sin asignar se muestran por separado. Los movimientos conciliados se protegen frente a cambios desde las páginas anteriores.
- Con la migración instalada, el resumen y las estadísticas usan saldos conciliados y distinguen ingresos ordinarios por fecha de caja de las aplicaciones por periodo. Estadísticas conserva una vista histórica separada. La ficha de inquilino centraliza datos, cargos, ingresos y fianzas; el PDF sigue siendo histórico. En Control de cobros se puede proponer un reparto por antigüedad o mes, editarlo y confirmarlo. Con la migración instalada, la liquidación de fianzas exige clasificación y conciliación completas; compensa deuda mediante aplicaciones a los cargos pendientes más antiguos, separa daños y calcula la devolución sin afirmar que se haya efectuado.
- Puedes clasificar cargos existentes individualmente o en grupo. En cada plantilla recurrente puedes configurar una clasificación automática para los cargos que se generen a partir de entonces. No altera cargos existentes. Las ubicaciones se basan en la ficha actual del inquilino; el historial por contrato es una mejora posterior.

## Importante
Esta es la primera implementación amplia del manual, todavía no validada de extremo a extremo en tu instalación. Antes de usar datos reales, prueba los flujos con datos ficticios y guarda copias externas. No expongas la aplicación a Internet sin HTTPS, credenciales de base de datos adecuadas y revisión de seguridad. El botón de ficha genera un PDF descargable directamente desde PHP.

## Menú lateral compartido
Todas las páginas autenticadas renderizan el menú mediante `app/sidebar.php`. Añade o reordena las opciones únicamente en ese archivo; cada vista pasa su sección activa a `render_sidebar()`. Las pantallas de administración mantienen Configuración activa y las fichas de inquilinos mantienen Inquilinos activo. El enlace Configuración solo se muestra al rol ADMIN, sin sustituir las comprobaciones de permisos de cada página. Login, instalación y descargas no necesitan menú lateral.

## Contratos e historial de ocupación (fase 1)
- Actualiza los archivos y, tras realizar una copia de seguridad, importa `migrations/20261203_contratos.sql` en la base existente. No modifica datos anteriores. En una instalación nueva la tabla se incluye en `database.sql`.
- Registra contratos desde el menú compartido o la ficha de inquilino. La precarga de la ficha requiere confirmación manual; no crea contratos históricos automáticamente.
- El registro guarda fechas, renta, vencimiento y fianza acordada. El fin previsto no termina una ocupación. Una salida real es inclusiva y no futura. No se permiten solapamientos para la misma unidad ni el mismo inquilino; no hay borrado de contratos.
- Crear un contrato por sí solo no modifica la generación de cargos ni la ficha operativa. Consulta la fase 2 para vincular movimientos y activar la facturación contractual. No uses cambios de unidad en fichas existentes para trasladar datos históricos.

## Integración económica y devoluciones (fase 2)
- Después de la migración de contratos y conciliación, haz backup e importa `migrations/20261203_contratos_economia.sql`. Desde Contratos → Movimientos vincula cargos y fianzas del mismo inquilino. Los ingresos se atribuyen según las aplicaciones a cargos vinculados; una transferencia puede cubrir varios contratos. No se asigna el historial automáticamente. La vinculación manual puede rectificarse con motivo, cuando no existen dependencias protegidas.
- Para liquidar una fianza con contrato, registra la salida real, vincula los cargos y concilia los ingresos del inquilino. Solo se compensa deuda del contrato asociado. Las devoluciones reales se registran en Devoluciones de fianzas, con fecha, importe, método y referencia. Verifica el historial de liquidaciones antiguas antes de considerar su saldo pendiente fiable.
- Ubicaciones muestra ocupación registrada y posibles ocupaciones de fichas sin contratos. La facturación automática sigue basada en la ficha antigua hasta activar expresamente el modo contractual; el cambio de unidad de esa ficha con contratos se bloquea por seguridad. Los informes generales por ubicación todavía usan la ficha actual. Consulta Movimientos para el saldo por contrato.

### Activación voluntaria de facturación contractual
- Contratos → Movimientos → Activar facturación contractual. Selecciona el mes actual sin cargos o el siguiente mes. Exige un contrato que cubra ese mes y no permite solapamientos mensuales. Desde ese mes se detiene la generación antigua por ficha; se usa la renta contractual y las demás plantillas de unidad o inquilino. Los nuevos cargos quedan vinculados en la misma transacción; las plantillas de alquiler no se usan en modo contractual. Las fianzas se registran aparte.
- No se permite prorratear dos ocupaciones del mismo inquilino en un mes. Cambios de renta de contratos ya facturados requieren nuevo contrato desde otro mes. La ficha antigua conserva su unidad; los informes generales por ubicación todavía requieren adaptación y no representan el historial contractual. Los saldos independientes están en Movimientos.

## Centro de copias local y remoto
- No requiere migraciones SQL. Los ajustes y el historial se guardan en la carpeta privada e ignorada `backups/` (no se incluyen en el SQL).
- Instala rclone en Windows (https://rclone.org/downloads/). Crea el remoto del proveedor y un remoto `crypt` sobre una carpeta dedicada, mediante `C:/rclone/rclone.exe --config C:/APP_Alquileres_privado/rclone.conf config`. Copia `config/backup-cloud.example.php` como `config/backup-cloud.local.php`, ajusta sus rutas y remoto. Guarda `rclone.conf` fuera de Apache; protege sus ACL y conserva las claves de cifrado fuera del ordenador. No se guardan tokens en la base de datos ni en Git.
- En Configuración → Backups, prueba la conexión, activa nube y elige frecuencia/retención. La subida comprime SQL, cifra por crypt y descarga de nuevo para verificar SHA-256 y contenido original. Se mantienen copias locales si falla la nube. Retención desactivada por defecto, aplicada únicamente tras copias programadas verificadas y solo a archivos programados de la carpeta exclusiva. Las manuales, importadas y previas a restaurar se conservan. Antes de borrar generaciones remotas se verifican las que se conservarán; antes de borrar SQL local se recupera y comprueba su copia remota. Las copias locales sin respaldo confirmado se conservan. Evita compartir la carpeta entre instalaciones.
- Programador de tareas de Windows: ejecuta cada hora el `php.exe` de tu WAMP con el argumento de ruta absoluta a `scripts/backup.php` (entre comillas). Selecciona ejecutar aunque no haya sesión, si la cuenta y permisos lo permiten. La tarea comprueba la frecuencia elegida y el último éxito; no se crea automáticamente. Prueba con la misma cuenta que usará la tarea y comprueba el historial. No se ejecuta si el equipo está apagado o la DB no está disponible. Si cifras la configuración rclone, proporciona RCLONE_CONFIG_PASS de forma segura al proceso; no se solicita contraseña de forma interactiva.
- La recuperación remota valida SHA-256 y guarda SQL local; la restauración es separada, requiere RESTAURAR y genera una copia previa. SQL DDL puede aplicar cambios parciales al fallar, por lo que prueba la restauración en una base de ensayo. El respaldo cubre la base de datos completa, incluidos documentos almacenados en SQL; no incluye configuración/credenciales. Mantén una copia externa de las claves y usa BitLocker/permisos NTFS para las copias locales.

Pruebas básicas sin base de datos ni nube: ejecuta `php scripts/test_backup.php`. Para validar extremo a extremo, crea una copia manual, recupérala desde la nube y verifica la restauración en una base de ensayo. No pruebes la restauración directamente sobre producción.

### Asistente de conexión simplificado
En Configuración → Copias de seguridad → Conectar nube se indica la ruta de `scripts/Conectar-nube.cmd`. Ejecútalo localmente en Windows. Permite elegir Google Drive, OneDrive o Dropbox, instalar rclone con WinGet previa confirmación, autorizar en el navegador, generar un remoto cifrado y guardar la configuración sin editar PHP. Guarda una copia segura de rclone.conf; las claves no son recuperables desde la nube. El asistente no sustituye conexiones manuales existentes. Puede crear una tarea que ejecuta PHP CLI cada hora mientras la sesión de Windows esté iniciada. Para ejecución sin sesión configura la tarea manualmente. Apache debe poder leer y actualizar la configuración privada. Las preferencias avanzadas, importación e historial se mantienen plegados en la interfaz.

La pantalla de backups separa Estado actual, Copias existentes, Ajustes e Historial. Crear y restaurar utilizan ventanas de confirmación; la próxima ejecución es estimada y depende del programador de Windows.

## Despliegue de copias en servidor Linux
- La aplicación no depende de WAMP. Instala PHP CLI (PDO MySQL y zlib), el cliente de la misma familia MySQL/MariaDB que la base de datos y rclone si utilizas nube. Habilita proc_open para la cuenta de ejecución. Comprueba las versiones de cliente/servidor antes de restaurar.
- Publica solo `public/` como DocumentRoot (revisa base_url). No uses las credenciales locales de WAMP en producción. Usa HTTPS, usuario de base de datos dedicado y permisos restringidos.
- Copia `config/backup-runtime.example.php` como `config/backup-runtime.local.php`. Configura un directorio externo, por ejemplo `/var/lib/app-alquileres/backups`, y declara todos los DocumentRoot en `web_roots`. Concede lectura y escritura únicamente a la cuenta que ejecuta PHP web y CLI. También se admite APP_BACKUP_DIR, con el mismo valor en ambos entornos. Si migras una instalación, mueve el contenido anterior de backups (incluidos archivos ocultos) durante una parada y verifica su acceso antes de reanudar las tareas.
- Configura el remoto rclone crypt bajo la cuenta de servicio mediante `rclone config --config /var/lib/app-alquileres/private/rclone.conf`; autoriza desde un navegador de confianza si el servidor no tiene navegador. Usa `config/backup-cloud.local.php` para apuntar a ese archivo privado. Conserva las claves y usa permisos 0600 para rclone.conf y 0700 para el directorio privado. No se ofrece aún autorización OAuth dentro de la web. El asistente Windows es exclusivo para desarrollo local.
- Programa `php scripts/backup.php` cada hora bajo la misma cuenta de servicio, no root. Ejemplo de crontab de esa cuenta: `0 * * * * /usr/bin/php /var/www/app-alquileres/scripts/backup.php`. La frecuencia real se elige en Ajustes; verifica el resultado en Estado actual. Ajusta las rutas al servidor. Puede usarse systemd timer en lugar de cron.
- En hosting compartido verifica que se permita PHP CLI, cron, proc_open y los clientes requeridos. Si el proveedor los bloquea, esta implementación de copias necesitará otro backend. No se instalan servicios ni se modifican permisos del servidor desde la web.

### Visibilidad de movimientos históricos
El resumen económico distingue ingresos ordinarios por fecha de cobro (incluidos los no conciliados), cargos registrados, deuda clasificada, aplicaciones y cargos sin revisar. El gráfico de seis meses y la tabla por inquilino muestran los cobros reales registrados aunque no estén asignados. Los saldos de deuda incompletos se identifican explícitamente. No se reclasifica ni se asigna automáticamente ningún movimiento antiguo.

### Informes por inmueble y contrato
Resumen, Estadísticas y matriz anual de Control de cobros atribuyen cargos y fianzas vinculados a la unidad del contrato. Los ingresos ordinarios se reparten por sus aplicaciones a cargos, sin duplicar transferencias; los importes sin asignar de inquilinos con contratos se conservan en Sin inmueble confirmado. Para inquilinos sin contratos se usa provisionalmente la ficha. Estadísticas permite filtrar por ubicación, unidad y contrato y muestra ingresos menos gastos registrados como resultado orientativo (no beneficio fiscal ni caja neta). La conciliación individual mantiene el historial completo para permitir pagos de varios contratos. Los listados antiguos de cargos/ingresos/fianzas, la vista histórica de estadísticas y los PDF antiguos mantienen sus filtros de ficha; no deben usarse como informes contractuales. No requiere migración ni cambia registros.

La comparativa de Estadísticas consolida contratos por ubicación y unidad, con acceso al detalle por contrato. Las tres agrupaciones describen los mismos movimientos, sin duplicar importes dentro de una agrupación.

Prueba aislada de agregación (sin DB): `php scripts/test_economy_properties.php`. La atribución real necesita pruebas de integración con MySQL/MariaDB.

## Gestión ampliada
Importar `migrations/20261203_gestion_ampliada.sql` después de las migraciones de conciliación y contratos. Propietarios permite asociar arrendadores a ubicaciones y contratos independientemente. Documentos admite PDF/JPG/PNG/WebP hasta 5 MB; guarda contenido privado en MEDIUMBLOB con SHA-256, incluido en las copias SQL. Archivo en lugar de borrado físico. Para restaurar copias con documentos, configura max_allowed_packet y límites PHP; los clientes usan 64M y volcados sin INSERT extendidos. Las importaciones web admiten hasta 512 MB si PHP lo permite; para mayores volúmenes usa el cliente SQL bajo supervisión del administrador. Las copias anteriores a la migración no incluyen estas tablas.

Recibos: PDF numerados de ingresos ordinarios, fianzas y devoluciones reales. Requieren arrendador explícito; por contrato solo se admite el importe aplicado. Se conserva la instantánea y se puede anular con motivo. Incidencias: mantenimiento por unidad, documentos relacionados, estado, fechas, presupuesto y coste. Con contrato y confirmación se puede registrar un único cargo clasificado. Costes de unidades vacías pueden registrarse mediante Gastos de inmuebles, sin inquilino.

Calendario y avisos internos: vencimientos de cargos clasificados y vinculados, contratos, incidencias y recordatorios manuales. No presupone impago de ingresos sin conciliar ni envía correo. Excel (.xlsx) desde Estadísticas respeta los filtros y exporta cifras numéricas, con notas de los criterios. Requiere PHP zip; no depende de Office ni de Windows.

Auditoría: tras gestión ampliada, importa `migrations/20261203_auditoria.sql` (requiere privilegio TRIGGER). Incluye 54 triggers de módulos históricos, sin passwords ni BLOB. El historial nuevo es visible solo para ADMIN; las operaciones nuevas de gestión ampliada registran cambios desde PHP. La importación de database.sql crea las tablas; la auditoría SQL se instala separadamente. No reconstruye cambios anteriores. Al migrar/restaurar en otro servidor comprueba permisos y definidores de triggers; conserva la copia previa. Rectificaciones: vínculos manuales sin dependencias y devoluciones erróneas con motivo; protege recibos activos. No revierte transferencias ni liquidaciones completas automáticamente.

Gastos de inmuebles: registra costes independientes por unidad, incluidos inmuebles vacíos; se agregan en informes por inmueble, no en cuentas de inquilinos. No duplicar cargos ya registrados. Importar banco: CSV UTF-8 con encabezado fecha;importe;concepto;referencia, máximo 200 filas; solo ingresos positivos, asignación manual a inquilino y confirmación; conserva huella para evitar reimportación y detecta coincidencias por fecha/importe. No hay integración bancaria directa. Para corregir un ingreso importado, retira primero aplicaciones y recibos; no se permite borrarlo físicamente por su trazabilidad.

Los formularios de gestión ampliada utilizan un estilo común para las casillas de verificación, con tamaño nativo y texto alineado horizontalmente.

### Conciliación asistida
Desde Control de cobros o el aviso del Resumen, abre Conciliación asistida, selecciona el inquilino y revisa la propuesta del historial completo. Usa las reglas de plantilla existentes y sugiere clasificación conservadora para alquiler y suministros. Se puede guardar únicamente clasificación, o también aplicaciones a ingresos existentes, y opcionalmente reglas futuras de plantillas sin regla previa. El reparto utiliza el periodo de alquiler del ingreso o, si falta, su mes de recepción; no salta de mes, no asigna meses con cargos ambiguos ni recibos activos y conserva sobrantes. Confirma la propuesta tras revisar: se recalcula bajo bloqueo y se rechaza si cambia. Las nuevas plantillas proponen clasificación editable y el alquiler base automático se clasifica al generarse. Al registrar un ingreso nuevo desde Ingresos se abre su reparto propuesto en Control de cobros. No se requiere nueva SQL.

Los nuevos cargos manuales también muestran una clasificación sugerida editable. En Control de cobros, los nuevos ingresos guardan la mensualidad elegida y el importe propone automáticamente un reparto del mes, salvo si el usuario ha editado o limpiado el reparto. La propuesta nunca se aplica sin guardar.

Control de cobros: cinco pestañas (Resumen, Cargos, Cobros, Conciliar e Historial), filtros comunes persistentes al guardar, navegación mensual directa y ventana de registro/aplicación. Conciliación asistida integrada en Conciliar; los enlaces antiguos redirigen a la nueva vista. Cargos filtra por mensualidad; Cobros e Historial por fecha de ingreso, con opción de historial completo. La conciliación individual mantiene todos los periodos y contratos disponibles. No hay migración SQL.

### Cabecera compartida
Todas las páginas autenticadas utilizan `app/topbar.php` y el estilo común de `public/assets/app.css`. El logo, identidad de usuario y cierre de sesión no dependen de la sección. Los filtros superiores pertenecen al resumen/listados generales: desde otros módulos abren el resumen, sin modificar los filtros particulares de cada módulo. Las acciones específicas se sitúan en el contenido. Las pantallas de login y configuración inicial conservan su diseño independiente. Las páginas autenticadas versionan la hoja de estilos mediante su fecha de modificación para evitar cachés obsoletas.

### Navegación por pestañas
`app/tabs.php` centraliza las nuevas pestañas de Configuración (identidad, categorías, usuarios, copias, auditoría), Estadísticas (resumen, mensual, ubicaciones, unidades, contratos, inquilinos y vista histórica), Propietarios (fichas y asignaciones) y Calendario (calendario, avisos, agenda, recordatorios). Se mantienen las rutas y permisos originales; los filtros estadísticos se conservan al cambiar de pestaña y Exportar Excel sigue exportando el conjunto filtrado. No requiere migración SQL.

### Interfaz visual
La cabecera y el menú utilizan iconos SVG locales (`app/icons.php`), estilos compartidos, navegación plegable en escritorio y acceso a avisos. La apariencia clara/oscura/automática y el plegado se guardan en localStorage del navegador; no se modifican datos ni configuración de identidad. Las pestañas principales, de copias, de cobros y de ficha utilizan el mismo estilo. El dashboard conserva todas las categorías e importes en un gráfico compacto. No hay CDN, dependencias externas ni migraciones SQL.

Las acciones habituales incorporan iconos junto a sus etiquetas mediante mejora progresiva; las confirmaciones puntuales con role=status se muestran como avisos flotantes descartables. Los errores y avisos económicos persistentes mantienen su posición. Sin JavaScript se conservan etiquetas y mensajes en línea.

La marca incluida utiliza `public/assets/logo-light.png` y `public/assets/logo-dark.png`, optimizados para la cabecera, con transparencia. `app/branding.php` mantiene compatible el valor histórico `assets/logo.svg` y conserva logos personalizados. La selección de apariencia cambia la imagen por CSS sin alterar su caja. El acceso utiliza la variante clara. No requiere migración SQL.
