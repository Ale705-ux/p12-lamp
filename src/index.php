<?php
/* p12-lamp - Imagen LAMP propia (Debian + Apache + PHP + MariaDB) */

/* Preparación: hora de inicio y funciones comunes (lib.php) */
$t0 = microtime(true);
require __DIR__ . '/lib.php';
$h = 'h';   // h() escapa el texto antes de mostrarlo en HTML

/* L - Linux: datos del sistema leídos de ficheros del contenedor */
$debian = trim((string)@file_get_contents('/etc/debian_version'));
$os = 'Debian GNU/Linux';
$osr = @file_get_contents('/etc/os-release') ?: '';
if (preg_match('/^PRETTY_NAME="?([^"\n]+)/m', $osr, $m)) $os = $m[1];
$kernel = php_uname('r');
$arch   = php_uname('m');
$mem = '';
$mi = @file_get_contents('/proc/meminfo') ?: '';
if (preg_match('/MemTotal:\s+(\d+)/', $mi, $m)) {
    $mem = round($m[1] / 1048576, 1) . ' GB';
}

/* A - Apache: versión y módulos cargados */
$apache = $_SERVER['SERVER_SOFTWARE'] ?? 'Apache';
$mods = function_exists('apache_get_modules') ? apache_get_modules() : [];
$interesan = ['mod_php', 'mod_rewrite', 'mod_headers', 'mod_mime', 'mod_dir'];
$modsShow = array_values(array_intersect($interesan, $mods));

/* P - PHP: versión, modo de funcionamiento y extensiones */
$php  = PHP_VERSION;
$sapi = PHP_SAPI;          // apache2handler = PHP dentro de Apache
$lista = ['pdo_mysql', 'mysqli', 'mbstring', 'curl', 'xml', 'opcache'];
$exts = array_values(array_filter($lista, 'extension_loaded'));
$memLimit = ini_get('memory_limit');

/* M - MariaDB: guardar esta visita y leer los datos de la base de datos */
if (getenv('DB_HOST')) {
    try { registrar_visita(db()); } catch (Throwable $e) {}
}
$db = datos_db();   // estado: ok, err u off; versión, visitas, últimas...
$db['titulo'] = ['ok'  => 'Conectada',
                 'err' => 'Error de conexión',
                 'off' => 'Sin base de datos'][$db['estado']];
$db['detalle'] = [
    'ok'  => 'PHP se conecta por PDO y registra cada visita.',
    'err' => 'El contenedor tiene los datos, pero MariaDB no responde.',
    'off' => 'Con Docker Compose y MariaDB esta parte guarda cada visita.',
][$db['estado']];

/* Métricas en directo: CPU, memoria y tiempo encendido (de /proc) */
$met = metricas();

/* Petición: cómo ha llegado el navegador y cuánto tarda la página */
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$proto  = $_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1';
$porProxy = ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$https  = $porProxy ? 'HTTPS (a través del proxy)' : 'HTTP';
$version = getenv('APP_VERSION') ?: '1.0';
$ms = fn() => number_format((microtime(true) - $t0) * 1000, 2, ',', '.');

/* Capas del Dockerfile que se dibujan al final de la página */
$capas = [
    ['base',   'FROM debian:trixie-slim',     'Debian 13 reducido'],
    ['meta',   'LABEL ...',                   'Autor, título y versión'],
    ['env',    'ENV TZ, APP_VERSION',         'Variables de la imagen'],
    ['apache', 'RUN apt-get install apache2', 'Servidor web y módulos'],
    ['php',    'php libapache2-mod-php ...',  'PHP y extensiones comunes'],
    ['web',    'COPY src/ /var/www/html/',    'La web (src)'],
    ['puerto', 'EXPOSE 80',                   'Puerto de Apache'],
    ['salud',  'HEALTHCHECK health.php',      'Comprobación cada 30 s'],
    ['cmd',    'CMD apachectl -D FOREGROUND', 'Apache en primer plano'],
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>p12-lamp &middot; Imagen LAMP propia</title>
<style>
:root{
  --bg:#0f0508; --bg2:#1a0a10; --card:rgba(255,255,255,.045); --line:rgba(255,255,255,.10);
  --txt:#f6ecef; --mut:#c9a9b3; --dim:#8e6f79; --gr:#8B1E3F; --gr2:#5C1324; --acc:#ff8fab;
  --ok:#3fb950; --err:#f85149; --off:#8e6f79;
  --base:#D6E4F0; --meta:#E4D7F5; --env:#FFF2B3; --apache:#F9CFCF; --php:#CFE3FF; --web:#D3F2D3; --puerto:#FFDDB8; --salud:#F8D3EC; --cmd:#C9F0F0;
}
*{box-sizing:border-box;margin:0;padding:0}
html{scroll-behavior:smooth}
body{font-family:"Segoe UI",system-ui,-apple-system,Roboto,Arial,sans-serif;background:var(--bg);color:var(--txt);line-height:1.55;overflow-x:hidden}
code,.mono{font-family:"Cascadia Code",Consolas,"JetBrains Mono",monospace}
a{color:inherit}
/* fondo */
.bgfx{position:fixed;inset:0;z-index:-1;overflow:hidden;background:radial-gradient(1200px 700px at 15% -10%,#3a0f1d 0%,transparent 60%),radial-gradient(900px 600px at 110% 20%,#2a0b16 0%,transparent 55%),var(--bg)}
.bgfx i{position:absolute;border-radius:50%;opacity:.35;will-change:transform}
.bgfx i:nth-child(1){width:520px;height:520px;left:-120px;top:30%;background:radial-gradient(circle,#8B1E3F 0%,transparent 65%);animation:fl 22s ease-in-out infinite}
.bgfx i:nth-child(2){width:420px;height:420px;right:-80px;top:-60px;background:radial-gradient(circle,#b0475f 0%,transparent 65%);animation:fl 26s ease-in-out infinite reverse}
.bgfx .grid{position:absolute;inset:0;background-image:linear-gradient(var(--line) 1px,transparent 1px),linear-gradient(90deg,var(--line) 1px,transparent 1px);background-size:56px 56px;mask-image:radial-gradient(ellipse at 50% 0%,#000 0%,transparent 70%);opacity:.35}
@keyframes fl{50%{transform:translate(60px,-40px) scale(1.08)}}
.wrap{max-width:1160px;margin-left:auto;margin-right:auto;padding-left:28px;padding-right:28px}
/* barra */
nav{position:sticky;top:0;z-index:10;backdrop-filter:saturate(1.4) blur(10px);background:rgba(15,5,8,.65);border-bottom:1px solid var(--line)}
nav .wrap{display:flex;align-items:center;gap:22px;height:62px}
.logo{display:flex;align-items:center;gap:10px;font-weight:700;letter-spacing:.3px}
.logo b{display:grid;place-items:center;width:32px;height:32px;border-radius:9px;background:linear-gradient(135deg,var(--gr),#c2416a);font-size:13px}
nav ul{display:flex;gap:18px;list-style:none;margin-left:auto;font-size:14px;color:var(--mut)}
nav ul a{text-decoration:none}nav ul a:hover{color:var(--txt)}
.pill{display:inline-flex;align-items:center;gap:8px;padding:5px 12px;border-radius:999px;border:1px solid var(--line);background:var(--card);font-size:13px;color:var(--mut)}
.dot{width:8px;height:8px;border-radius:50%;background:var(--off);box-shadow:0 0 0 0 currentColor}
.dot.ok{background:var(--ok);color:rgba(63,185,80,.55);animation:pulse 2s infinite}
.dot.err{background:var(--err)}
@keyframes pulse{0%{box-shadow:0 0 0 0 currentColor}70%{box-shadow:0 0 0 9px transparent}100%{box-shadow:0 0 0 0 transparent}}
/* hero */
.hero{display:grid;grid-template-columns:1.15fr .85fr;gap:48px;align-items:center;padding:78px 0 56px}
.eyebrow{font-size:13px;letter-spacing:2.5px;text-transform:uppercase;color:var(--acc);font-weight:600}
h1{font-size:clamp(38px,5.2vw,62px);line-height:1.04;margin:14px 0 18px;letter-spacing:-1.2px}
h1 span{background:linear-gradient(90deg,#fff 0%,#ffb3c6 55%,#ff7a9c 100%);-webkit-background-clip:text;background-clip:text;color:transparent}
.lead{font-size:18px;color:var(--mut);max-width:560px}
.chips{display:flex;flex-wrap:wrap;gap:10px;margin-top:26px}
.chip{padding:7px 13px;border-radius:10px;background:var(--card);border:1px solid var(--line);font-size:13px}
.chip em{font-style:normal;color:var(--dim);margin-right:6px}
/* pila LAMP */
.stack{position:relative;height:340px;perspective:1100px}
.layer{position:absolute;left:50%;width:300px;height:78px;margin-left:-150px;border-radius:16px;display:flex;align-items:center;gap:16px;padding:0 20px;
  border:1px solid rgba(255,255,255,.16);box-shadow:0 18px 40px rgba(0,0,0,.45);transform:rotateX(52deg) rotateZ(-38deg);transform-style:preserve-3d;
  animation:rise .9s cubic-bezier(.2,.8,.2,1) both}
.layer .k{font-size:30px;font-weight:800;width:38px}
.layer .n{font-weight:700}.layer .d{font-size:12px;opacity:.8}
.layer.l1{top:228px;background:linear-gradient(135deg,#3a1520,#5a2030);animation-delay:.05s}
.layer.l2{top:160px;background:linear-gradient(135deg,#6b1f34,#9a2d4b);animation-delay:.2s}
.layer.l3{top:92px;background:linear-gradient(135deg,#7a2a4f,#b0475f);animation-delay:.35s}
.layer.l4{top:24px;background:linear-gradient(135deg,#a33b5e,#e0718f);animation-delay:.5s}
.layer:hover{filter:brightness(1.15)}
@keyframes rise{from{opacity:0;transform:rotateX(52deg) rotateZ(-38deg) translateZ(-60px) translateY(40px)}}
/* secciones */
section{padding:64px 0 24px}
.sh{display:flex;align-items:end;justify-content:space-between;gap:20px;margin-bottom:24px}
.sh h2{font-size:28px;letter-spacing:-.4px}
.sh p{color:var(--mut);max-width:520px;font-size:15px}
.cards{display:grid;grid-template-columns:repeat(4,1fr);gap:16px}
.card{position:relative;padding:22px;border-radius:18px;background:var(--card);border:1px solid var(--line);overflow:hidden;transition:transform .25s,border-color .25s}
.card:hover{transform:translateY(-4px);border-color:rgba(255,143,171,.45)}
.card .big{font-size:44px;font-weight:800;line-height:1;opacity:.16;position:absolute;right:16px;top:10px}
.card h3{font-size:13px;letter-spacing:1.6px;text-transform:uppercase;color:var(--acc);margin-bottom:10px}
.card .v{font-size:21px;font-weight:700;margin-bottom:12px;word-break:break-word}
.kv{list-style:none;font-size:13px;color:var(--mut);display:grid;gap:6px}
.kv li{display:flex;justify-content:space-between;gap:10px;border-top:1px dashed var(--line);padding-top:6px}
.kv li b{color:var(--txt);font-weight:600;text-align:right}
.tags{display:flex;flex-wrap:wrap;gap:6px;margin-top:12px}
.tags span{font-size:11.5px;padding:3px 8px;border-radius:6px;background:rgba(255,255,255,.07);border:1px solid var(--line)}
.card.db{border-left:3px solid var(--off)}.card.db.ok{border-left-color:var(--ok)}.card.db.err{border-left-color:var(--err)}
/* base de datos */
.dbwrap{display:grid;grid-template-columns:.9fr 1.1fr;gap:16px}
.counter{font-size:64px;font-weight:800;letter-spacing:-2px;background:linear-gradient(90deg,#fff,#ff9ab3);-webkit-background-clip:text;background-clip:text;color:transparent}
table{width:100%;border-collapse:collapse;font-size:14px}
th,td{padding:10px 12px;text-align:left;border-bottom:1px solid var(--line)}
th{font-size:12px;letter-spacing:1.2px;text-transform:uppercase;color:var(--dim);font-weight:600}
tr:first-child td{color:#fff}
.empty{color:var(--dim);font-size:14px;padding:18px 0}
/* flujo */
.flow{display:grid;grid-template-columns:repeat(4,1fr);gap:0;position:relative;padding:26px;border-radius:20px;background:var(--card);border:1px solid var(--line)}
.node{text-align:center;position:relative;z-index:1}
.node .ic{width:64px;height:64px;margin:0 auto 12px;border-radius:18px;display:grid;place-items:center;font-weight:800;font-size:22px;background:linear-gradient(135deg,var(--gr2),var(--gr));border:1px solid rgba(255,255,255,.18)}
.node b{display:block}.node small{color:var(--mut);font-size:12.5px}
.track{position:absolute;left:12.5%;right:12.5%;top:58px;height:2px;background:linear-gradient(90deg,transparent,rgba(255,143,171,.5),transparent)}
.pk{position:absolute;top:-4px;width:10px;height:10px;border-radius:50%;background:#ffd1dc;box-shadow:0 0 14px 4px rgba(255,143,171,.7);animation:go 3.2s linear infinite}
.pk:nth-child(2){animation-delay:1.6s}
@keyframes go{0%{left:0;opacity:0}8%{opacity:1}92%{opacity:1}100%{left:100%;opacity:0}}
/* capas */
.layers{display:grid;gap:10px}
.lr{display:grid;grid-template-columns:46px 1fr auto;align-items:center;gap:16px;padding:12px 16px;border-radius:14px;background:var(--card);border:1px solid var(--line);animation:up .6s cubic-bezier(.2,.8,.2,1) both;transition:transform .2s,border-color .2s}
.lr:hover{transform:translateX(6px);border-color:rgba(255,143,171,.45)}
.lr .n{width:46px;height:46px;border-radius:12px;display:grid;place-items:center;font-weight:800;color:#2a0a12}
.lr code{font-size:14px}
.lr span{color:var(--mut);font-size:13px;text-align:right}
.c-base{background:var(--base)}.c-meta{background:var(--meta)}.c-env{background:var(--env)}.c-apache{background:var(--apache)}.c-php{background:var(--php)}
.c-web{background:var(--web)}.c-puerto{background:var(--puerto)}.c-salud{background:var(--salud)}.c-cmd{background:var(--cmd)}
.live{display:grid;grid-template-columns:repeat(4,1fr);gap:16px}
.gauge{position:relative;width:150px;margin:4px auto 6px}.gauge svg{width:100%;display:block}
.gauge path{fill:none;stroke-width:10;stroke-linecap:round}.g-bg{stroke:rgba(255,255,255,.08)}
.g-fg{stroke:url(#none);stroke:#ff7a9c;stroke-dasharray:157;stroke-dashoffset:157;transition:stroke-dashoffset .8s ease}
.gauge b{position:absolute;left:0;right:0;bottom:2px;text-align:center;font-size:22px}
#spark{width:100%;display:block;margin:6px 0 10px}
.bar{height:10px;border-radius:99px;background:rgba(255,255,255,.08);overflow:hidden;margin:10px 0 12px}
.bar i{display:block;height:100%;width:0;background:linear-gradient(90deg,#8B1E3F,#ff7a9c);transition:width .8s ease}
.mut{color:var(--mut);font-size:13px}
.btn{margin-top:14px;width:100%;padding:10px;border-radius:12px;border:1px solid rgba(255,143,171,.45);background:linear-gradient(135deg,var(--gr2),var(--gr));color:#fff;font-weight:600;cursor:pointer;transition:filter .2s,transform .1s}
.btn:hover{filter:brightness(1.15)}.btn:active{transform:scale(.98)}.btn:disabled{opacity:.4;cursor:not-allowed}
.navs{display:grid;gap:10px}.nv{display:grid;grid-template-columns:70px 1fr 34px;align-items:center;gap:10px;font-size:13px}
.nv .tr{height:10px;border-radius:99px;background:rgba(255,255,255,.08);overflow:hidden}.nv .tr i{display:block;height:100%;background:linear-gradient(90deg,#8B1E3F,#ff9ab3);transition:width .8s}
.nv b{text-align:right}
tr.new td{animation:flash 1.6s ease}
@keyframes flash{0%{background:rgba(255,143,171,.25)}100%{background:transparent}}
.counter.bump{animation:bump .5s}@keyframes bump{40%{transform:scale(1.08)}}
/* peticion */
.req{display:grid;grid-template-columns:repeat(4,1fr);gap:16px}
.req .card .v{font-size:17px}
footer{margin-top:40px;padding:30px 0 40px;border-top:1px solid var(--line);color:var(--dim);font-size:13px}
footer .wrap{display:flex;justify-content:space-between;gap:20px;flex-wrap:wrap}
footer .wrap{align-items:center}
.qr{display:flex;align-items:center;gap:16px;padding:12px 18px 12px 12px;border:1px solid var(--line);border-radius:16px;background:var(--card);color:var(--txt);text-decoration:none;transition:transform .25s,border-color .25s,box-shadow .25s}
.qr:hover{transform:translateY(-3px);border-color:var(--acc);box-shadow:0 10px 30px rgba(139,30,63,.35)}
.qr img{width:112px;height:112px;border-radius:10px;background:#fff;padding:4px;display:block}
.qr b{display:block;font-size:15px;color:var(--txt)}
.qr small{display:block;color:var(--mut);font-size:12.5px;margin-top:2px}
.qr .mono{color:var(--acc);font-size:12.5px;margin-top:6px;display:block}
.reveal{animation:up .8s cubic-bezier(.2,.8,.2,1) both}
section.reveal:nth-of-type(1){animation-delay:.15s}section.reveal:nth-of-type(2){animation-delay:.25s}section.reveal:nth-of-type(3){animation-delay:.35s}section.reveal:nth-of-type(4){animation-delay:.45s}section.reveal:nth-of-type(5){animation-delay:.55s}
@keyframes up{from{opacity:0;transform:translateY(18px)}}
@media(max-width:980px){.hero,.dbwrap{grid-template-columns:1fr}.cards,.req,.live{grid-template-columns:repeat(2,1fr)}nav ul{display:none}.stack{height:320px}}
@media(max-width:560px){.cards,.req,.flow,.live{grid-template-columns:1fr}.track{display:none}.lr{grid-template-columns:46px 1fr}.lr span{display:none}}
@media(prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important}}
</style>
</head>
<body>
<div class="bgfx"><i></i><i></i><div class="grid"></div></div>

<nav><div class="wrap">
  <div class="logo"><b>P12</b> p12-lamp</div>
  <ul><li><a href="#estado">Estado</a></li><li><a href="#directo">En directo</a></li><li><a href="#datos">Base de datos</a></li><li><a href="#flujo">Petici&oacute;n</a></li><li><a href="#imagen">Imagen</a></li></ul>
  <a class="pill" href="info.php" target="_blank" style="text-decoration:none">phpinfo()</a>
  <span class="pill"><span class="dot ok" id="hb"></span><span id="hbt">Contenedor activo</span></span>
</div></nav>

<header class="wrap hero">
  <div class="reveal">
    <div class="eyebrow">Docker &middot; Pr&aacute;ctica 12 SRI &amp; SAD</div>
    <h1>Imagen <span>LAMP</span> propia,<br>de un Dockerfile a producci&oacute;n.</h1>
    <p class="lead">Debian, Apache y PHP empaquetados en una sola imagen, publicada en Docker Hub y desplegada junto a MariaDB. Todo lo que ves en esta p&aacute;gina lo calcula PHP en el momento, dentro del contenedor.</p>
    <div class="chips">
      <span class="chip"><em>imagen</em><span class="mono">alex157879/p12-lamp:<?= $h($version) ?></span></span>
      <span class="chip"><em>generada en</em><span class="mono" id="gen"><?= $ms() ?> ms</span></span>
      <span class="chip"><em>hora</em><span class="mono" id="clock"><?= date('H:i:s') ?></span></span>
    </div>
  </div>
  <div class="stack" aria-hidden="true">
    <div class="layer l1"><span class="k">L</span><div><div class="n">Linux</div><div class="d"><?= $h($os) ?></div></div></div>
    <div class="layer l2"><span class="k">A</span><div><div class="n">Apache</div><div class="d"><?= $h($apache) ?></div></div></div>
    <div class="layer l3"><span class="k">M</span><div><div class="n">MariaDB</div><div class="d"><?= $db['estado'] === 'ok' ? $h($db['version']) : $db['titulo'] ?></div></div></div>
    <div class="layer l4"><span class="k">P</span><div><div class="n">PHP</div><div class="d">PHP <?= $h($php) ?> &middot; <?= $h($sapi) ?></div></div></div>
  </div>
</header>

<main>
<section id="estado" class="wrap reveal">
  <div class="sh"><h2>Estado de la pila</h2><p>Cada tarjeta lee sus datos del propio contenedor: ficheros del sistema, el servidor web y el int&eacute;rprete de PHP.</p></div>
  <div class="cards">
    <article class="card"><span class="big">L</span><h3>Linux</h3><div class="v"><?= $h($os) ?></div>
      <ul class="kv"><li>Versi&oacute;n<b>Debian <?= $h($debian ?: 'desconocida') ?></b></li><li>Kernel (host)<b class="mono"><?= $h($kernel) ?></b></li><li>Arquitectura<b><?= $h($arch) ?></b></li><?php if ($mem): ?><li>Memoria<b><?= $h($mem) ?></b></li><?php endif; ?></ul></article>
    <article class="card"><span class="big">A</span><h3>Apache</h3><div class="v"><?= $h($apache) ?></div>
      <ul class="kv"><li>M&oacute;dulos cargados<b><?= count($mods) ?: '&mdash;' ?></b></li><li>Protocolo<b><?= $h($proto) ?></b></li><li>Logs<b>stdout / stderr</b></li></ul>
      <div class="tags"><?php foreach ($modsShow as $m): ?><span><?= $h($m) ?></span><?php endforeach; ?></div></article>
    <article class="card db <?= $db['estado'] ?>"><span class="big">M</span><h3>MariaDB</h3><div class="v"><?= $db['titulo'] ?></div>
      <ul class="kv"><li>Servidor<b><?= $db['version'] ? $h($db['version']) : '&mdash;' ?></b></li><li>Conexi&oacute;n<b><?= $db['ms'] !== null ? $h($db['ms']) . ' ms' : '&mdash;' ?></b></li><li>Visitas<b><?= $db['estado'] === 'ok' ? $db['visitas'] : '&mdash;' ?></b></li></ul></article>
    <article class="card"><span class="big">P</span><h3>PHP</h3><div class="v">PHP <?= $h($php) ?></div>
      <ul class="kv"><li>Modo<b><?= $h($sapi) ?></b></li><li>memory_limit<b><?= $h($memLimit) ?></b></li><li>Zona horaria<b><?= $h(date_default_timezone_get()) ?></b></li></ul>
      <div class="tags"><?php foreach ($exts as $e): ?><span><?= $h($e) ?></span><?php endforeach; ?></div></article>
  </div>
</section>

<section id="directo" class="wrap reveal">
  <div class="sh"><h2>En directo</h2><p>La p&aacute;gina pregunta a <code>api.php</code> cada 3 segundos y se actualiza sin recargar. Los datos salen de <code>/proc</code> dentro del contenedor.</p></div>
  <div class="live">
    <article class="card"><h3>Carga de CPU</h3>
      <div class="gauge"><svg viewBox="0 0 120 70"><path class="g-bg" d="M10 62 A50 50 0 0 1 110 62"/><path class="g-fg" id="gCpu" d="M10 62 A50 50 0 0 1 110 62"/></svg><b id="cpuPct">&ndash;</b></div>
      <canvas id="spark" height="56"></canvas>
      <ul class="kv"><li>Media 1 / 5 / 15 min<b class="mono" id="load">&ndash;</b></li><li>N&uacute;cleos<b id="cpus"><?= (int)$met['cpus'] ?></b></li></ul></article>
    <article class="card"><h3>Memoria del host</h3>
      <div class="v"><span id="ramU">&ndash;</span> <small class="mut">/ <span id="ramT">&ndash;</span> GB</small></div>
      <div class="bar"><i id="ramBar"></i></div>
      <ul class="kv"><li>En uso<b id="ramPct">&ndash;</b></li><li>PHP (esta petici&oacute;n)<b id="phpMem">&ndash;</b></li><li>Procesos en el contenedor<b id="procs">&ndash;</b></li></ul></article>
    <article class="card"><h3>Tiempo encendido</h3>
      <div class="v mono" id="upC">&ndash;</div><small class="mut">contenedor (desde que arranc&oacute; Apache)</small>
      <ul class="kv" style="margin-top:12px"><li>Host<b class="mono" id="upH">&ndash;</b></li><li>Hora del servidor<b class="mono" id="srvTime">&ndash;</b></li><li>Respuesta de la API<b class="mono" id="apiMs">&ndash;</b></li></ul></article>
    <article class="card db <?= $db['estado'] ?>"><h3>Visitas</h3>
      <div class="counter" id="vTot" data-n="<?= (int)$db['visitas'] ?>"><?= (int)$db['visitas'] ?></div>
      <ul class="kv"><li>Hoy<b id="vHoy">&ndash;</b></li><li>Conexi&oacute;n a MariaDB<b class="mono" id="dbMs">&ndash;</b></li></ul>
      <button id="btnVisita" class="btn" <?= $db['estado'] === 'ok' ? '' : 'disabled' ?>>+ Registrar visita</button></article>
  </div>
</section>

<section id="datos" class="wrap reveal">
  <div class="sh"><h2>La M de LAMP</h2><p><?= $db['detalle'] ?></p></div>
  <div class="dbwrap">
    <div class="card db <?= $db['estado'] ?>">
      <h3>Visitas por navegador</h3>
      <div id="navs" class="navs"><p class="empty">Sin datos todav&iacute;a.</p></div>
      <ul class="kv" style="margin-top:14px"><li>Estado<b><?= $db['titulo'] ?></b></li><li>Tabla<b class="mono">visitas</b></li><li>Acceso<b>PDO &middot; pdo_mysql</b></li></ul>
    </div>
    <div class="card">
      <h3>&Uacute;ltimas visitas</h3>
      <?php if ($db['estado'] === 'ok'): ?>
      <table><thead><tr><th>#</th><th>Fecha</th><th>Navegador</th></tr></thead><tbody id="tbV">
        <?php foreach ($db['ultimas'] as $r): ?><tr><td class="mono"><?= (int)$r['id'] ?></td><td class="mono"><?= $h($r['f']) ?></td><td><?= $h($r['navegador']) ?></td></tr><?php endforeach; ?>
      </tbody></table>
      <?php else: ?><p class="empty">Sin datos todav&iacute;a. Cuando la imagen se despliega con MariaDB, aqu&iacute; aparece cada recarga de la p&aacute;gina.</p><?php endif; ?>
    </div>
  </div>
</section>

<section id="flujo" class="wrap reveal">
  <div class="sh"><h2>Recorrido de una petici&oacute;n</h2><p>Lo que ocurre entre que pulsas Intro y ves esta p&aacute;gina.</p></div>
  <div class="flow">
    <div class="track"><span class="pk"></span><span class="pk"></span></div>
    <div class="node"><div class="ic">&#8599;</div><b>Navegador</b><small>pide la p&aacute;gina</small></div>
    <div class="node"><div class="ic">A</div><b>Apache</b><small>recibe la petici&oacute;n</small></div>
    <div class="node"><div class="ic">P</div><b>PHP</b><small>mod_php ejecuta index.php</small></div>
    <div class="node"><div class="ic">M</div><b>MariaDB</b><small>guarda y consulta la visita</small></div>
  </div>
  <div class="req" style="margin-top:16px">
    <article class="card"><h3>M&eacute;todo</h3><div class="v mono"><?= $h($metodo) ?></div></article>
    <article class="card"><h3>Conexi&oacute;n</h3><div class="v"><?= $https ?></div></article>
    <article class="card"><h3>Generada en</h3><div class="v mono"><?= $ms() ?> ms</div></article>
    <article class="card"><h3>Salud</h3><div class="v" id="health">Comprobando&hellip;</div></article>
  </div>
</section>

<section id="imagen" class="wrap reveal">
  <div class="sh"><h2>C&oacute;mo est&aacute; hecha la imagen</h2><p>Las instrucciones del Dockerfile, en orden, con los mismos colores que en la documentaci&oacute;n.</p></div>
  <div class="layers">
    <?php foreach ($capas as $i => [$cl, $cmd, $txt]): ?>
    <div class="lr" style="animation-delay:<?= 0.5 + $i * 0.07 ?>s"><div class="n c-<?= $cl ?>"><?= $i + 1 ?></div><code><?= $h($cmd) ?></code><span><?= $txt ?></span></div>
    <?php endforeach; ?>
  </div>
</section>
</main>

<footer><div class="wrap">
  <div>
    <span>Alejandro Padilla Acedo &middot; 2&ordm; ASIR &middot; IES Polit&eacute;cnico Jes&uacute;s Mar&iacute;n</span><br>
    <span class="mono">p12-lamp v<?= $h($version) ?> &middot; <?= date('d/m/Y') ?></span>
  </div>
  <a class="qr" href="https://github.com/Ale705-ux" target="_blank" rel="noopener" title="Abrir mi perfil de GitHub">
    <img src="img/qr-github.svg" alt="C&oacute;digo QR de mi perfil de GitHub" width="112" height="112" loading="lazy">
    <span><b>Mi GitHub</b><small>Escanea el c&oacute;digo o pulsa aqu&iacute;:<br>c&oacute;digo y manuales de los despliegues</small><span class="mono">github.com/Ale705-ux</span></span>
  </a>
</div></footer>

<script>
(()=>{
  const ck=document.getElementById('clock');
  setInterval(()=>{ck.textContent=new Date().toLocaleTimeString('es-ES',{timeZone:'Europe/Madrid'});},1000);
  const $=id=>document.getElementById(id);
  const dur=s=>{const d=Math.floor(s/86400),h=Math.floor(s%86400/3600),m=Math.floor(s%3600/60),x=s%60;return (d?d+'d ':'')+String(h).padStart(2,'0')+':'+String(m).padStart(2,'0')+':'+String(x).padStart(2,'0');};
  const esc=t=>String(t).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
  const hist=[];const cv=$('spark'),cx=cv.getContext('2d');
  function spark(){const w=cv.width=cv.clientWidth*devicePixelRatio,h=cv.height=56*devicePixelRatio;cx.clearRect(0,0,w,h);if(hist.length<2)return;
    const mx=Math.max(1,...hist);cx.beginPath();hist.forEach((v,i)=>{const x=i*(w/(30-1)),y=h-(v/mx)*(h-6)-3;i?cx.lineTo(x,y):cx.moveTo(x,y);});
    cx.strokeStyle='#ff7a9c';cx.lineWidth=2*devicePixelRatio;cx.stroke();cx.lineTo((hist.length-1)*(w/29),h);cx.lineTo(0,h);cx.closePath();
    const g=cx.createLinearGradient(0,0,0,h);g.addColorStop(0,'rgba(255,122,156,.35)');g.addColorStop(1,'rgba(255,122,156,0)');cx.fillStyle=g;cx.fill();}
  let upC=0,upH=0,lastTotal=+$('vTot').dataset.n,firstId=null;
  setInterval(()=>{if(upC){upC++;upH++;$('upC').textContent=dur(upC);$('upH').textContent=dur(upH);}},1000);
  function pinta(d){
    const m=d.metricas,pct=Math.min(100,Math.round(m.carga[0]*100/m.cpus));
    $('cpuPct').textContent=pct+'%';$('gCpu').style.strokeDashoffset=157-157*pct/100;
    $('load').textContent=m.carga.map(x=>x.toFixed(2)).join(' / ');
    hist.push(m.carga[0]);if(hist.length>30)hist.shift();spark();
    $('ramU').textContent=m.ram_usada.toFixed(2);$('ramT').textContent=m.ram_total.toFixed(2);$('ramBar').style.width=m.ram_pct+'%';$('ramPct').textContent=m.ram_pct+' %';
    $('phpMem').textContent=m.php_mem+' KB';$('procs').textContent=m.procesos;
    upC=m.up_cont;upH=m.up_host;$('upC').textContent=dur(upC);$('upH').textContent=dur(upH);
    $('srvTime').textContent=d.hora;$('apiMs').textContent=d.ms+' ms';
    const db=d.db;
    if(db.estado==='ok'){
      const v=$('vTot');v.textContent=db.visitas;if(db.visitas!==lastTotal){v.classList.remove('bump');void v.offsetWidth;v.classList.add('bump');lastTotal=db.visitas;}
      $('vHoy').textContent=db.hoy;$('dbMs').textContent=db.ms+' ms';
      const tb=$('tbV');if(tb){const top=db.ultimas.length?db.ultimas[0].id:null;
        tb.innerHTML=db.ultimas.map((r,i)=>'<tr'+(firstId!==null&&r.id>firstId?' class="new"':'')+'><td class="mono">'+r.id+'</td><td class="mono">'+esc(r.f)+'</td><td>'+esc(r.navegador)+'</td></tr>').join('');firstId=top;}
      const mx=Math.max(1,...db.navegadores.map(x=>+x.c));
      $('navs').innerHTML=db.navegadores.length?db.navegadores.map(x=>'<div class="nv"><span>'+esc(x.n)+'</span><div class="tr"><i style="width:'+(x.c*100/mx)+'%"></i></div><b>'+x.c+'</b></div>').join(''):'<p class="empty">Sin datos todav&iacute;a.</p>';
    }
  }
  const api=(post)=>fetch('api.php'+(post?'?visita=1':''),{method:post?'POST':'GET',cache:'no-store'}).then(r=>r.json()).then(pinta).catch(()=>{});
  api();setInterval(()=>api(),3000);
  $('btnVisita').addEventListener('click',()=>api(true));
  addEventListener('resize',spark);
  const hb=document.getElementById('hb'),hbt=document.getElementById('hbt'),hv=document.getElementById('health');
  const check=()=>fetch('health.php',{cache:'no-store'}).then(r=>{const ok=r.ok;hb.className='dot '+(ok?'ok':'err');hbt.textContent=ok?'Contenedor activo':'Sin respuesta';hv.textContent=ok?'healthy':'unhealthy';})
    .catch(()=>{hb.className='dot err';hbt.textContent='Sin respuesta';hv.textContent='unhealthy';});
  check();setInterval(check,15000);
})();
</script>
</body>
</html>
