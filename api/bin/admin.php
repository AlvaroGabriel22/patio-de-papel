<?php
declare(strict_types=1);

/**
 * Gestão de administradores do painel pelo terminal (desenvolvimento ou SSH).
 * Em produção sem SSH, use scripts/prod-ops.sh (mesma lógica, via /api/ops).
 *
 *   php api/bin/admin.php create  email@dominio   cria (pede a senha; ou use ADMIN_PASSWORD no ambiente)
 *   php api/bin/admin.php password email@dominio  troca a senha
 *   php api/bin/admin.php reset-2fa email@dominio celular perdido: o próximo login cadastra o 2FA de novo
 *   php api/bin/admin.php unlock  email@dominio   remove o bloqueio de 15 min
 */

use KitNatal\Auth\AdminAccounts;
use KitNatal\Auth\Password;
use KitNatal\Db;
use KitNatal\Security\AuditLog;

require dirname(__DIR__) . '/src/bootstrap.php';

[$_, $cmd, $email] = $argv + [null, null, null];
if (!in_array($cmd, ['create', 'password', 'reset-2fa', 'unlock'], true) || !$email) {
    fwrite(STDERR, "uso: php api/bin/admin.php create|password|reset-2fa|unlock email@dominio\n");
    exit(1);
}

function askPassword(): string
{
    $env = getenv('ADMIN_PASSWORD');
    if ($env !== false && $env !== '') {
        return $env;
    }
    $tty = stream_isatty(STDIN);
    if ($tty) {
        shell_exec('stty -echo');
    }
    fwrite(STDOUT, 'Senha (mín. ' . Password::MIN_LENGTH . ' caracteres): ');
    $p1 = rtrim((string) fgets(STDIN), "\r\n");
    fwrite(STDOUT, "\nRepita a senha: ");
    $p2 = rtrim((string) fgets(STDIN), "\r\n");
    if ($tty) {
        shell_exec('stty echo');
    }
    fwrite(STDOUT, "\n");
    if ($p1 !== $p2) {
        fwrite(STDERR, "As senhas não conferem.\n");
        exit(1);
    }
    return $p1;
}

$pdo = Db::pdo();
$accounts = new AdminAccounts($pdo, new AuditLog($pdo));
try {
    match ($cmd) {
        'create' => $accounts->create($email, askPassword(), 'cli'),
        'password' => $accounts->changePassword($email, askPassword(), 'cli'),
        'reset-2fa' => $accounts->resetTotp($email, 'cli'),
        'unlock' => $accounts->unlock($email, 'cli'),
    };
    echo [
        'create' => "Admin criado. No primeiro login o painel mostra o QR code do 2FA.\n",
        'password' => "Senha trocada. Sessões abertas foram encerradas.\n",
        'reset-2fa' => "2FA removido. O próximo login vai pedir para cadastrar de novo.\n",
        'unlock' => "Desbloqueado.\n",
    ][$cmd];
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
