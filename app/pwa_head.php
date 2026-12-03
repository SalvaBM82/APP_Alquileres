<link rel="manifest" href="manifest.webmanifest">
<meta name="theme-color" content="#1b2638">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="apple-touch-icon" href="assets/pwa-192.png">
<script src="assets/app-messages.js?v=<?=filemtime(__DIR__.'/../public/assets/app-messages.js')?>" defer></script>
<script src="assets/pwa.js?v=<?=filemtime(__DIR__.'/../public/assets/pwa.js')?>" defer></script>

<?php if(function_exists('current_user')&&function_exists('csrf_token')&&in_array(current_user()['rol']??'',['ADMIN','GESTOR'],true)):?>
<?php require_once __DIR__.'/google_calendar_interval.php'; $gcPollSeconds=gc_interval_seconds($GLOBALS['pdo'],(int)current_user()['id']); ?>
<meta name="gc-auto-csrf" content="<?=e(csrf_token())?>" data-pending="<?=!empty($_SESSION['gc_sync_pending'])?'1':'0'?>" data-interval="<?=$gcPollSeconds?>">
<script src="assets/google-calendar-auto.js?v=<?=filemtime(__DIR__.'/../public/assets/google-calendar-auto.js')?>" defer></script>
<?php endif;?>
