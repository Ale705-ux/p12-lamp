<?php
/* Funciones comunes de index.php y api.php */
date_default_timezone_set(getenv('TZ') ?: 'Europe/Madrid');

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* Conexión con MariaDB (solo si el contenedor recibe DB_HOST) */
function db(): ?PDO {
    static $pdo = false;
    if ($pdo !== false) return $pdo;
    $pdo = null;
    if ($host = getenv('DB_HOST')) {
        $t = microtime(true);
        $pdo = new PDO("mysql:host=$host;dbname=" . getenv('DB_NAME') . ';charset=utf8mb4', getenv('DB_USER'), getenv('DB_PASS'),
                       [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]);
        $GLOBALS['db_ms'] = round((microtime(true) - $t) * 1000, 1);
        $pdo->exec('CREATE TABLE IF NOT EXISTS visitas (id INT AUTO_INCREMENT PRIMARY KEY, fecha DATETIME NOT NULL, navegador VARCHAR(40) NOT NULL)');
    }
    return $pdo;
}

function navegador(): string {
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    return str_contains($ua, 'Edg/') ? 'Edge' : (str_contains($ua, 'Firefox') ? 'Firefox' : (str_contains($ua, 'Chrome') ? 'Chrome' : (str_contains($ua, 'curl') ? 'curl' : 'Otro')));
}

function registrar_visita(PDO $pdo): void {
    $pdo->prepare('INSERT INTO visitas (fecha, navegador) VALUES (NOW(), ?)')->execute([navegador()]);
}

/* Datos de la base de datos para pintar la página o la API */
function datos_db(): array {
    $d = ['estado' => 'off', 'version' => '', 'ms' => null, 'visitas' => 0, 'hoy' => 0, 'ultimas' => [], 'navegadores' => []];
    try {
        $pdo = db();
        if (!$pdo) return $d;
        $d['ms'] = $GLOBALS['db_ms'] ?? null;
        $d['version'] = $pdo->query('SELECT VERSION()')->fetchColumn();
        $d['visitas'] = (int)$pdo->query('SELECT COUNT(*) FROM visitas')->fetchColumn();
        $d['hoy'] = (int)$pdo->query('SELECT COUNT(*) FROM visitas WHERE DATE(fecha) = CURDATE()')->fetchColumn();
        $d['ultimas'] = $pdo->query('SELECT id, DATE_FORMAT(fecha, "%d/%m/%Y %H:%i:%s") f, navegador FROM visitas ORDER BY id DESC LIMIT 6')->fetchAll(PDO::FETCH_ASSOC);
        $d['navegadores'] = $pdo->query('SELECT navegador n, COUNT(*) c FROM visitas GROUP BY navegador ORDER BY c DESC')->fetchAll(PDO::FETCH_ASSOC);
        $d['estado'] = 'ok';
    } catch (Throwable $e) {
        $d['estado'] = 'err';
    }
    return $d;
}

/* Métricas en directo leídas de /proc */
function metricas(): array {
    $m = ['carga' => [0, 0, 0], 'cpus' => 1, 'ram_total' => 0, 'ram_usada' => 0, 'ram_pct' => 0, 'up_host' => 0, 'up_cont' => 0,
          'php_mem' => round(memory_get_usage() / 1024, 1), 'procesos' => 0];
    if (is_readable('/proc/loadavg')) $m['carga'] = array_map('floatval', array_slice(explode(' ', file_get_contents('/proc/loadavg')), 0, 3));
    if (is_readable('/proc/cpuinfo')) $m['cpus'] = max(1, substr_count(file_get_contents('/proc/cpuinfo'), "\nprocessor") + 1);
    if (is_readable('/proc/meminfo')) {
        $mi = file_get_contents('/proc/meminfo');
        preg_match('/MemTotal:\s+(\d+)/', $mi, $a); preg_match('/MemAvailable:\s+(\d+)/', $mi, $b);
        if ($a && $b) {
            $m['ram_total'] = round($a[1] / 1048576, 2); $m['ram_usada'] = round(($a[1] - $b[1]) / 1048576, 2);
            $m['ram_pct'] = round(($a[1] - $b[1]) * 100 / $a[1], 1);
        }
    }
    if (is_readable('/proc/uptime')) {
        $m['up_host'] = (int)explode(' ', file_get_contents('/proc/uptime'))[0];
        /* El contenedor arrancó cuando arrancó su proceso 1 (Apache): campo 22 de /proc/1/stat, en ticks de 1/100 s */
        if (is_readable('/proc/1/stat')) {
            $st = explode(' ', substr(strrchr(file_get_contents('/proc/1/stat'), ')'), 2));
            if (isset($st[19])) $m['up_cont'] = max(0, $m['up_host'] - intdiv((int)$st[19], 100));
        }
    }
    $m['procesos'] = count(glob('/proc/[0-9]*', GLOB_ONLYDIR) ?: []);
    return $m;
}
