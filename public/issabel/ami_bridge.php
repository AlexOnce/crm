<?php

/**
 * ============================================================================
 * PUENTE HTTPS (PUERTO 443) PARA ASTERISK AMI EN ISSABEL PBX
 * ============================================================================
 * Propósito:
 * Permitir que un hosting compartido (cPanel) que tiene bloqueado el puerto
 * saliente 5038 TCP pueda comunicarse con Asterisk AMI a través del puerto
 * estándar 443 (HTTPS) sin bloqueos de firewall.
 *
 * Instalación en el servidor Issabel (186.121.251.146 / callcenter.tamep.bo):
 * Copiar este archivo en: /var/www/html/ami_bridge.php
 * Permisos recomendados: chown asterisk:asterisk /var/www/html/ami_bridge.php && chmod 644 /var/www/html/ami_bridge.php
 * ============================================================================
 */
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Bridge-Token');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$rawInput = file_get_contents('php://input');
$payload = json_decode($rawInput ?: '{}', true);
if (! is_array($payload)) {
    $payload = $_POST;
}

$action = $payload['action'] ?? ($_GET['action'] ?? 'ping');

if ($action === 'ping') {
    echo json_encode([
        'success' => true,
        'bridge' => 'Issabel HTTPS AMI Bridge v1.0',
        'php_version' => PHP_VERSION,
        'timestamp' => date('c'),
    ]);
    exit;
}

$amiHost = '127.0.0.1';
$amiPort = (int) ($payload['ami_port'] ?? 5038);
$username = (string) ($payload['username'] ?? '');
$secret = (string) ($payload['secret'] ?? '');
$sipDriver = strtolower((string) ($payload['sip_driver'] ?? 'sip'));
$publicHost = (string) ($payload['public_host'] ?? ($_SERVER['SERVER_ADDR'] ?? '186.121.251.146'));
$timeout = (int) ($payload['timeout'] ?? 10);

if ($username === '' || $secret === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error_type' => 'MISSING_CREDENTIALS',
        'message' => 'Faltan credenciales AMI (username o secret) en la petición al puente HTTPS.',
    ]);
    exit;
}

/**
 * Funciones auxiliares para comunicación AMI local (127.0.0.1:5038)
 */
function amiOpenSocket(string $host, int $port, int $timeout)
{
    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client(
        "tcp://{$host}:{$port}",
        $errno,
        $errstr,
        $timeout,
        STREAM_CLIENT_CONNECT
    );

    if (! $socket || ! is_resource($socket)) {
        throw new Exception("No se pudo conectar localmente a Asterisk AMI ({$host}:{$port}): [{$errno}] {$errstr}");
    }

    stream_set_timeout($socket, $timeout);

    return $socket;
}

function amiWrite($socket, array $headers): void
{
    $out = '';
    foreach ($headers as $k => $v) {
        $safeVal = str_replace(["\r", "\n"], ' ', (string) $v);
        $out .= "{$k}: {$safeVal}\r\n";
    }
    $out .= "\r\n";
    fwrite($socket, $out);
    fflush($socket);
}

function amiReadBlock($socket, int $timeout): array
{
    $headers = [];
    $start = time();

    while (! feof($socket) && (time() - $start) < $timeout) {
        $line = fgets($socket, 4096);
        if ($line === false) {
            break;
        }
        $line = trim($line);
        if ($line === '') {
            if (! empty($headers)) {
                break;
            }

            continue;
        }
        if (strpos($line, ':') !== false) {
            [$k, $v] = explode(':', $line, 2);
            $headers[trim($k)] = trim($v);
        }
    }

    return $headers;
}

function amiReadResponse($socket, string $actionId, int $timeout): array
{
    $start = time();
    while (! feof($socket) && (time() - $start) < $timeout) {
        $block = amiReadBlock($socket, $timeout);
        if (empty($block)) {
            continue;
        }
        if (isset($block['Response']) && ($block['ActionID'] ?? $actionId) === $actionId) {
            return $block;
        }
    }

    return [];
}

function amiLogin($socket, string $username, string $secret, int $timeout): array
{
    $actionId = 'login_'.uniqid();
    amiWrite($socket, [
        'Action' => 'Login',
        'Username' => $username,
        'Secret' => $secret,
        'Events' => 'off',
        'ActionID' => $actionId,
    ]);

    $resp = amiReadResponse($socket, $actionId, $timeout);
    $ok = strtolower($resp['Response'] ?? '') === 'success';

    return [
        'success' => $ok,
        'message' => $resp['Message'] ?? ($ok ? 'Authentication accepted' : 'Authentication failed'),
    ];
}

function amiLogoff($socket, int $timeout): void
{
    try {
        amiWrite($socket, ['Action' => 'Logoff']);
        amiReadBlock($socket, 2);
    } catch (Throwable $e) {
        // Ignorar al cerrar
    }
}

function amiDispatchMessage(
    $socket,
    string $toExtension,
    string $message,
    ?string $imageUrl,
    string $sourceExtension,
    string $sipDriver,
    string $publicHost,
    array $mediaMeta,
    int $timeout
): array {
    $destination = $sipDriver === 'pjsip' ? "pjsip:{$toExtension}" : "sip:{$toExtension}";
    $fromHeader = "\"Call Center TAMep\" <sip:{$sourceExtension}@{$publicHost}>";
    $textMessage = trim($message);
    $textSuccess = true;
    $imageSuccess = true;
    $lastError = null;

    if ($textMessage !== '') {
        $actionId = 'msg_txt_'.uniqid();
        amiWrite($socket, [
            'Action' => 'MessageSend',
            'To' => $destination,
            'From' => $fromHeader,
            'Base64Body' => base64_encode($textMessage),
            'ActionID' => $actionId,
        ]);

        $response = amiReadResponse($socket, $actionId, $timeout);
        if (strtolower($response['Response'] ?? '') !== 'success') {
            $textSuccess = false;
            $lastError = $response['Message'] ?? "No se pudo entregar el texto a la extensión {$toExtension}.";
        }
    }

    if (! empty($imageUrl)) {
        if ($textMessage !== '') {
            usleep(800000);
        }

        if (! empty($mediaMeta['rcs_xml'])) {
            $rcsXml = $mediaMeta['rcs_xml'];
        } else {
            $fileName = $mediaMeta['name'] ?? basename(parse_url($imageUrl, PHP_URL_PATH) ?: 'imagen.png');
            $fileSize = (int) ($mediaMeta['size'] ?? 102400);
            $mimeType = $mediaMeta['mime'] ?? 'image/png';
            $until = gmdate('Y-m-d\TH:i:s\Z', time() + (30 * 86400));

            $rcsXml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".
                '<file xmlns="urn:gsma:params:xml:ns:rcs:rcs:fthttp">'."\n".
                '  <file-info type="file">'."\n".
                '    <file-size>'.$fileSize.'</file-size>'."\n".
                '    <file-name>'.htmlspecialchars($fileName, ENT_XML1, 'UTF-8').'</file-name>'."\n".
                '    <content-type>'.htmlspecialchars($mimeType, ENT_XML1, 'UTF-8').'</content-type>'."\n".
                '    <data url="'.htmlspecialchars($imageUrl, ENT_XML1, 'UTF-8').'" until="'.$until.'"/>'."\n".
                '  </file-info>'."\n".
                '</file>';
        }

        $actionIdImg = 'msg_img_'.uniqid();
        amiWrite($socket, [
            'Action' => 'MessageSend',
            'To' => $destination,
            'From' => $fromHeader,
            'Base64Body' => base64_encode($rcsXml),
            'Variable' => 'content-type=application/vnd.gsma.rcs-ft-http+xml',
            'ActionID' => $actionIdImg,
        ]);

        $responseImg = amiReadResponse($socket, $actionIdImg, $timeout);
        if (strtolower($responseImg['Response'] ?? '') !== 'success') {
            $imageSuccess = false;
            $lastError = $responseImg['Message'] ?? "No se pudo entregar la imagen a la extensión {$toExtension}.";
        }
    }

    if ($textSuccess && $imageSuccess) {
        return [
            'success' => true,
            'message' => "Comunicado entregado exitosamente a la extensión {$toExtension}.",
        ];
    }

    return [
        'success' => false,
        'message' => $lastError ?: "Error al despachar a la extensión {$toExtension}.",
    ];
}

function amiCleanCallerIdName(string $rawCallerId, string $ext): string
{
    $name = preg_replace('/<[^>]*>/', '', $rawCallerId);
    $name = trim((string) $name, " \t\n\r\0\x0B\"'");
    $name = trim((string) preg_replace('/\s+/', ' ', $name));

    if ($name === '' || strcasecmp($name, 'device') === 0 || $name === $ext) {
        return '';
    }

    return $name;
}

function amiExtractCi(string $text, string $ext = ''): string
{
    $clean = trim($text);
    if ($clean === '') {
        return '';
    }

    // Quitar etiquetas <...> tipo <520>
    $withoutAngle = trim((string) preg_replace('/<[^>]*>/', ' ', $clean));

    if (preg_match_all('/\b(\d{5,10}(?:-[A-Z0-9]{1,2}|[A-Z]{1,2})?)\b/iu', $withoutAngle, $matches)) {
        foreach ($matches[1] as $cand) {
            $upper = strtoupper(trim($cand));
            if ($ext !== '' && $upper === $ext && strlen($ext) <= 4) {
                continue;
            }

            return $upper;
        }
    }

    return '';
}

function amiLoadExtensionProfiles($socket, array $extList, int $timeout): array
{
    $profiles = [];

    $setField = function (string $ext, string $field, string $val) use (&$profiles): void {
        if ($val === '') {
            return;
        }
        if (! isset($profiles[$ext])) {
            $profiles[$ext] = ['name' => '', 'ci' => ''];
        }
        if ($profiles[$ext][$field] === '') {
            $profiles[$ext][$field] = $val;
        }
    };

    // 1. Lectura directa ultrarrápida desde /etc/asterisk/sip_additional.conf (si tiene permisos en Issabel)
    $sipConfPath = '/etc/asterisk/sip_additional.conf';
    if (is_file($sipConfPath) && is_readable($sipConfPath)) {
        $lines = @file($sipConfPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($lines)) {
            $currentSection = null;
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === ';') {
                    continue;
                }
                if (preg_match('/^\[([^\]]+)\]$/', $line, $m)) {
                    $currentSection = trim($m[1]);
                    continue;
                }
                if ($currentSection === null || strpos($line, '=') === false) {
                    continue;
                }
                [$key, $val] = explode('=', $line, 2);
                $key = strtolower(trim($key));
                $val = trim($val);

                if ($key === 'callerid') {
                    $setField($currentSection, 'name', amiCleanCallerIdName($val, $currentSection));
                    $setField($currentSection, 'ci', amiExtractCi($val, $currentSection));
                } elseif (in_array($key, ['accountcode', 'ci', 'carnet', 'dni', 'outboundcid'], true)) {
                    $ciVal = amiExtractCi($val, $currentSection);
                    $setField($currentSection, 'ci', $ciVal !== '' ? $ciVal : strtoupper($val));
                } elseif ($key === 'description') {
                    $setField($currentSection, 'name', amiCleanCallerIdName($val, $currentSection));
                    $setField($currentSection, 'ci', amiExtractCi($val, $currentSection));
                } elseif ($key === 'setvar' && preg_match('/^(?:CI|CARNET|DNI|DOCUMENTO)\s*=\s*(.+)$/i', $val, $svm)) {
                    $setField($currentSection, 'ci', strtoupper(trim($svm[1])));
                }
            }
        }
    }

    // 2. Fallback AMI 1: GetConfig sobre sip_additional.conf (1 sola llamada AMI)
    if (empty($profiles)) {
        $actionId = 'cfg_'.uniqid();
        amiWrite($socket, [
            'Action' => 'GetConfig',
            'Filename' => 'sip_additional.conf',
            'ActionID' => $actionId,
        ]);
        $resp = amiReadResponse($socket, $actionId, $timeout);
        if (strtolower($resp['Response'] ?? '') === 'success') {
            $categories = [];
            foreach ($resp as $k => $v) {
                if (preg_match('/^Category-(\d+)$/i', $k, $m)) {
                    $categories[$m[1]] = trim($v);
                }
            }
            foreach ($resp as $k => $v) {
                if (preg_match('/^Line-(\d+)-\d+$/i', $k, $m)) {
                    $ext = $categories[$m[1]] ?? null;
                    if ($ext === null || strpos($v, '=') === false) {
                        continue;
                    }
                    [$key, $val] = explode('=', $v, 2);
                    $key = strtolower(trim($key));
                    $val = trim($val);

                    if ($key === 'callerid') {
                        $setField($ext, 'name', amiCleanCallerIdName($val, $ext));
                        $setField($ext, 'ci', amiExtractCi($val, $ext));
                    } elseif (in_array($key, ['accountcode', 'ci', 'carnet', 'dni', 'outboundcid'], true)) {
                        $ciVal = amiExtractCi($val, $ext);
                        $setField($ext, 'ci', $ciVal !== '' ? $ciVal : strtoupper($val));
                    } elseif ($key === 'description') {
                        $setField($ext, 'name', amiCleanCallerIdName($val, $ext));
                        $setField($ext, 'ci', amiExtractCi($val, $ext));
                    } elseif ($key === 'setvar' && preg_match('/^(?:CI|CARNET|DNI|DOCUMENTO)\s*=\s*(.+)$/i', $val, $svm)) {
                        $setField($ext, 'ci', strtoupper(trim($svm[1])));
                    }
                }
            }
        }
    }

    // 3. Fallback AMI 2: SIPshowpeer para extensiones sin nombre o sin CI
    $missing = array_values(array_filter($extList, fn ($e) => empty($profiles[$e]['name']) || empty($profiles[$e]['ci'])));
    if (! empty($missing)) {
        $peerTimeout = min($timeout, 3);
        foreach ($missing as $ext) {
            $actionId = 'peer_'.uniqid();
            amiWrite($socket, [
                'Action' => 'SIPshowpeer',
                'Peer' => $ext,
                'ActionID' => $actionId,
            ]);
            $resp = amiReadResponse($socket, $actionId, $peerTimeout);
            if (strtolower($resp['Response'] ?? '') === 'success') {
                $rawCid = (string) ($resp['Callerid'] ?? ($resp['Description'] ?? ''));
                $setField($ext, 'name', amiCleanCallerIdName($rawCid, $ext));

                $accCode = trim((string) ($resp['Accountcode'] ?? ''));
                if ($accCode !== '' && strcasecmp($accCode, '<unknown>') !== 0) {
                    $ciVal = amiExtractCi($accCode, $ext);
                    $setField($ext, 'ci', $ciVal !== '' ? $ciVal : strtoupper($accCode));
                }
                $setField($ext, 'ci', amiExtractCi($rawCid, $ext));
                if (! empty($resp['Description'])) {
                    $setField($ext, 'ci', amiExtractCi((string) $resp['Description'], $ext));
                }
            }
        }
    }

    // 4. Si la propia extensión tiene >= 5 dígitos (registro con CI como extensión), usarla como CI
    foreach ($extList as $ext) {
        if (empty($profiles[$ext]['ci']) && strlen($ext) >= 5 && ctype_digit($ext)) {
            $setField($ext, 'ci', $ext);
        }
    }

    return $profiles;
}

$socket = null;
try {
    $socket = amiOpenSocket($amiHost, $amiPort, $timeout);
    $banner = trim((string) fgets($socket, 1024));

    $login = amiLogin($socket, $username, $secret, $timeout);
    if (! $login['success']) {
        amiLogoff($socket, $timeout);
        echo json_encode([
            'success' => false,
            'error_type' => 'AUTH_FAILED',
            'message' => 'Fallo de autenticación: '.$login['message'],
            'diagnostic' => "Asterisk local (127.0.0.1:{$amiPort}) rechazó las credenciales del usuario '{$username}'. Verifica en /etc/asterisk/manager_custom.conf que el usuario '{$username}', su secret y permit=127.0.0.1/255.255.255.0 (además de permit=216.246.47.120/255.255.255.255) estén configurados.",
            'banner' => $banner,
        ]);
        exit;
    }

    if ($action === 'test') {
        amiLogoff($socket, $timeout);
        echo json_encode([
            'success' => true,
            'message' => 'Conexión y autenticación exitosas con Issabel AMI (vía Puente HTTPS Puerto 443).',
            'error_type' => null,
            'diagnostic' => 'Conexión HTTPS (Puerto 443) -> Asterisk AMI (127.0.0.1:5038) funcionando al 100%.',
            'banner' => $banner ?: 'Asterisk Call Manager (HTTPS Bridge)',
        ]);
        exit;
    }

    if ($action === 'extensions') {
        $actionId = 'peers_'.uniqid();
        amiWrite($socket, [
            'Action' => 'SIPpeers',
            'ActionID' => $actionId,
        ]);

        $extensions = [];
        $startTime = time();
        while (! feof($socket) && (time() - $startTime) < $timeout) {
            $block = amiReadBlock($socket, $timeout);
            if (empty($block)) {
                continue;
            }

            $event = $block['Event'] ?? '';
            if ($event === 'PeerlistComplete') {
                break;
            }

            if ($event === 'PeerEntry') {
                $rawName = trim((string) ($block['ObjectName'] ?? ''));
                // Filtrar solo extensiones numéricas de usuarios (excluye troncales como goip / chip 2)
                if ($rawName !== '' && ctype_digit($rawName)) {
                    $status = $block['Status'] ?? 'UNKNOWN';
                    $ip = $block['IPaddress'] ?? '-';
                    $isOnline = strpos(strtoupper($status), 'OK') !== false;
                    $inlineDesc = amiCleanCallerIdName((string) ($block['Description'] ?? ''), $rawName);

                    $extensions[] = [
                        'extension' => $rawName,
                        'name' => $inlineDesc,
                        'ip' => $ip === '-none-' ? '-' : $ip,
                        'status' => $status,
                        'online' => $isOnline,
                    ];
                }
            }
        }

        // Resolver nombres de usuario y carnet (CI) desde Issabel
        $extNumbers = array_column($extensions, 'extension');
        $resolvedProfiles = amiLoadExtensionProfiles($socket, $extNumbers, $timeout);
        foreach ($extensions as &$item) {
            $extNum = $item['extension'];
            $profile = $resolvedProfiles[$extNum] ?? ['name' => '', 'ci' => ''];
            $displayName = $profile['name'] !== '' ? $profile['name'] : ($item['name'] ?? '');
            $item['name'] = $displayName !== '' ? $displayName : "Usuario Ext. {$extNum}";
            $item['ci'] = $profile['ci'] !== '' ? $profile['ci'] : (strlen($extNum) >= 5 ? $extNum : '');
            $item['has_name'] = $displayName !== '';
        }
        unset($item);

        amiLogoff($socket, $timeout);
        usort($extensions, function ($a, $b) {
            if ($a['online'] !== $b['online']) {
                return $a['online'] ? -1 : 1;
            }
            return strnatcasecmp($a['name'], $b['name']);
        });

        echo json_encode([
            'success' => true,
            'extensions' => $extensions,
            'banner' => $banner,
        ]);
        exit;
    }

    if ($action === 'send_message') {
        $toExtension = trim((string) ($payload['to_extension'] ?? ''));
        $message = (string) ($payload['message'] ?? '');
        $imageUrl = $payload['image_url'] ?? null;
        $fromExtension = (string) ($payload['from_extension'] ?? '1');
        $mediaMeta = is_array($payload['media_meta'] ?? null) ? $payload['media_meta'] : [];

        $res = amiDispatchMessage(
            $socket,
            $toExtension,
            $message,
            $imageUrl,
            $fromExtension,
            $sipDriver,
            $publicHost,
            $mediaMeta,
            $timeout
        );

        amiLogoff($socket, $timeout);
        echo json_encode($res);
        exit;
    }

    if ($action === 'send_bulk') {
        $toExtensions = is_array($payload['extensions'] ?? null) ? $payload['extensions'] : [];
        $message = (string) ($payload['message'] ?? '');
        $imageUrl = $payload['image_url'] ?? null;
        $fromExtension = (string) ($payload['from_extension'] ?? '1');
        $mediaMeta = is_array($payload['media_meta'] ?? null) ? $payload['media_meta'] : [];

        $total = count($toExtensions);
        $sent = 0;
        $failed = 0;
        $details = [];

        foreach ($toExtensions as $ext) {
            $ext = trim((string) $ext);
            if ($ext === '') {
                continue;
            }

            $res = amiDispatchMessage(
                $socket,
                $ext,
                $message,
                $imageUrl,
                $fromExtension,
                $sipDriver,
                $publicHost,
                $mediaMeta,
                $timeout
            );
            $details[$ext] = $res;

            if ($res['success']) {
                $sent++;
            } else {
                $failed++;
            }

            usleep(50000);
        }

        amiLogoff($socket, $timeout);
        echo json_encode([
            'success' => true,
            'total' => $total,
            'sent' => $sent,
            'failed' => $failed,
            'details' => $details,
        ]);
        exit;
    }

    amiLogoff($socket, $timeout);
    echo json_encode([
        'success' => false,
        'message' => "Acción no reconocida: {$action}",
    ]);
} catch (Throwable $e) {
    echo json_encode([
        'success' => false,
        'error_type' => 'LOCAL_AMI_ERROR',
        'message' => $e->getMessage(),
        'diagnostic' => 'El puente HTTPS en Issabel no pudo conectarse a Asterisk local (127.0.0.1:5038). Verifica que el servicio asterisk esté corriendo en Issabel.',
    ]);
} finally {
    if (is_resource($socket)) {
        @fclose($socket);
    }
}
