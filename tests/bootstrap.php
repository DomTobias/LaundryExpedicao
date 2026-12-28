<?php
/**
 * Bootstrap dos testes: usa um diretório de dados temporário e isolado
 * (nunca o banco real do usuário nem o MySQL central).
 */
if (!getenv('LE_DATA_DIR')) {
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'le_test_' . getmypid();
    @mkdir($dir, 0700, true);
    putenv("LE_DATA_DIR=$dir");
}
require_once __DIR__ . '/../Config/database.php';
AppConfig::bootTimezone();

$GLOBALS['__pass'] = 0;
$GLOBALS['__fail'] = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    if ($ok) {
        $GLOBALS['__pass']++;
        echo "  [OK]   $name\n";
    } else {
        $GLOBALS['__fail']++;
        echo "  [FALHA] $name\n" . ($detail !== '' ? "         $detail\n" : '');
    }
}

function done(): void
{
    $p = $GLOBALS['__pass']; $f = $GLOBALS['__fail'];
    echo "\n  $p aprovado(s), $f falha(s)\n";
    exit($f ? 1 : 0);
}

/** Abre um banco SQLite novo e migrado em arquivo temporário. */
function freshDb(string $name = 'test'): PDO
{
    $path = getenv('LE_DATA_DIR') . DIRECTORY_SEPARATOR . $name . '_' . bin2hex(random_bytes(3)) . '.db';
    $pdo = Database::open($path);
    Migrator::migrate($pdo, false);
    Database::reset($pdo);
    return $pdo;
}
