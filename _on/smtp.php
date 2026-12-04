<?php
/** Cliente SMTP mínimo (SSL/TLS/STARTTLS + AUTH LOGIN/PLAIN), sem dependências. */

function on_smtp_read($fp): string
{
    $out = '';
    while (($line = fgets($fp, 1024)) !== false) {
        $out .= $line;
        if (strlen($line) < 4 || $line[3] === ' ') {
            break;
        }
    }
    return $out;
}

function on_smtp_cmd($fp, string $cmd, array $ok, string &$log): bool
{
    if ($cmd !== '') {
        fwrite($fp, $cmd . "\r\n");
    }
    $r = on_smtp_read($fp);
    $log .= ($cmd !== '' ? '> ' . (stripos($cmd, 'AUTH') === 0 || preg_match('~^[A-Za-z0-9+/=]{8,}$~', $cmd) ? '(credenciais)' : $cmd) . "\n" : '') . '< ' . trim($r) . "\n";
    return in_array((int)substr($r, 0, 3), $ok, true);
}

/** @return array{0:bool,1:string} [sucesso, log/erro] */
function on_send_mail(string $to, string $subject, string $body, ?array $smtp = null): array
{
    $s = $smtp ?? on_cfg('smtp', []);
    $host = trim((string)($s['host'] ?? ''));
    if ($host === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return [false, 'Configure o servidor SMTP e informe um e-mail de destino válido.'];
    }
    $port = (int)($s['port'] ?: 587);
    $sec = (string)($s['secure'] ?? 'tls');
    $from = trim((string)($s['from_email'] ?: $s['user']));
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
        return [false, 'Informe um e-mail remetente válido.'];
    }
    $log = '';
    $errno = 0;
    $errstr = '';
    $fp = @stream_socket_client(($sec === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 12);
    if (!$fp) {
        return [false, "Não foi possível conectar em $host:$port ($errstr)"];
    }
    stream_set_timeout($fp, 12);
    $host2 = preg_replace('~[^A-Za-z0-9.-]~', '', $_SERVER['HTTP_HOST'] ?? 'localhost') ?: 'localhost';
    try {
        if (!on_smtp_cmd($fp, '', [220], $log)) {
            throw new RuntimeException('Servidor não respondeu corretamente.');
        }
        if (!on_smtp_cmd($fp, 'EHLO ' . $host2, [250], $log)) {
            throw new RuntimeException('EHLO recusado.');
        }
        if ($sec === 'tls') {
            if (!on_smtp_cmd($fp, 'STARTTLS', [220], $log)) {
                throw new RuntimeException('STARTTLS recusado.');
            }
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('Falha ao negociar TLS.');
            }
            on_smtp_cmd($fp, 'EHLO ' . $host2, [250], $log);
        }
        if (trim((string)$s['user']) !== '') {
            if (!on_smtp_cmd($fp, 'AUTH LOGIN', [334], $log)
                || !on_smtp_cmd($fp, base64_encode($s['user']), [334], $log)
                || !on_smtp_cmd($fp, base64_encode((string)$s['pass']), [235], $log)) {
                throw new RuntimeException('Usuário ou senha SMTP recusados.');
            }
        }
        if (!on_smtp_cmd($fp, 'MAIL FROM:<' . $from . '>', [250], $log)) {
            throw new RuntimeException('Remetente recusado.');
        }
        if (!on_smtp_cmd($fp, 'RCPT TO:<' . $to . '>', [250, 251], $log)) {
            throw new RuntimeException('Destinatário recusado.');
        }
        if (!on_smtp_cmd($fp, 'DATA', [354], $log)) {
            throw new RuntimeException('DATA recusado.');
        }
        $name = trim((string)($s['from_name'] ?? ''));
        $h = [
            'Date: ' . date('r'),
            'From: ' . ($name !== '' ? '=?UTF-8?B?' . base64_encode($name) . '?= ' : '') . '<' . $from . '>',
            'To: <' . $to . '>',
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        $rt = trim((string)($s['reply_to'] ?? ''));
        if ($rt !== '' && filter_var($rt, FILTER_VALIDATE_EMAIL)) {
            $h[] = 'Reply-To: <' . $rt . '>';
        }
        $msg = implode("\r\n", $h) . "\r\n\r\n" . chunk_split(base64_encode($body));
        fwrite($fp, $msg . "\r\n.\r\n");
        $r = on_smtp_read($fp);
        $log .= '< ' . trim($r) . "\n";
        if ((int)substr($r, 0, 3) !== 250) {
            throw new RuntimeException('Mensagem recusada pelo servidor.');
        }
        on_smtp_cmd($fp, 'QUIT', [221], $log);
        fclose($fp);
        return [true, $log];
    } catch (Throwable $ex) {
        @fclose($fp);
        return [false, $ex->getMessage() . "\n\n" . $log];
    }
}
