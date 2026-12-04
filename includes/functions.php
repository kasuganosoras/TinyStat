<?php
defined('LOCALE') or exit;
include(__DIR__ . "/../locales/" . LOCALE . ".php");
include(__DIR__ . "/phpmailer.php");
include(__DIR__ . "/smtp.php");
include(__DIR__ . "/exception.php");
include(__DIR__ . "/discord.php");
include(__DIR__ . "/freemobile.php");
include(__DIR__ . "/kook.php");
include(__DIR__ . "/dingtalk.php");
include(__DIR__ . "/wecom.php");

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

function SendEmail($to, $subject, $content) {
    $mail = new PHPMailer();
    $mail->isSMTP();
    // $mail->SMTPDebug   = SMTP::DEBUG_SERVER;
    $mail->Host        = _E('SMTP_HOST');
    $mail->SMTPAuth    = true;
    $mail->Username    = _E('SMTP_USER');
    $mail->Password    = _E('SMTP_PASS');
    $mail->SMTPSecure  = _E('SMTP_MODE');
    $mail->Port        = _E('SMTP_PORT');
    $mail->CharSet     = "UTF-8";
    $mail->SMTPAutoTLS = false;
    $mail->SMTPOptions = [
        'ssl' => [
            'verify_peer'       => _E('SMTP_VERI'),
            'verify_peer_name'  => _E('SMTP_VERI'),
            'verify_depth'      => 3,
            'allow_self_signed' => !_E('SMTP_VERI'),
        ],
    ];
    $mail->setFrom(_E('SMTP_FROM'));
    $mail->addAddress($to);
    $mail->isHTML(true);
    $mail->Subject = $subject;
    $mail->Body    = $content;
    $mail->send();
    // PrintLog($mail->ErrorInfo);
}

function SendDiscordCard($name, $status, $reason = null) {
    $discord = new Discord(_E('DISCORD_CHANNEL'), _E('DISCORD_TOKEN'));
    $result = $discord->sendMessage([
        "username" => _E('DISCORD_USERNAME'),
        "embeds" => [
            [
                "fields" => [
                    [
                        "name" => _U('notify.card.title'),
                        "value" => _U('notify.card.description'),
                    ],
                    [
                        "name" => _U('notify.card.field.service'),
                        "value" => $name,
                        "inline" => true,
                    ],
                    [
                        "name" => _U('notify.card.field.status'),
                        "value" => $status,
                        "inline" => true,
                    ],
                    [
                        "name" => _U('notify.card.field.reason'),
                        "value" => $reason ?? _U('notify.reason.none'),
                    ],
                ],
            ]
        ]
    ]);
    // PrintLog($result);
}

function sendFreeMobileMsg($name, $status, $reason = null) {
    $freeMobile = new FreeMobile(_E('FREEMOBILE_USER'), _E('FREEMOBILE_PASS'));
    $result = $freeMobile->sendMessage(_UF('notify.freemobile.content', $name, $status, $reason ?? _U('notify.reason.none')));
}

function SendKookCard($name, $status, $reason = null) {
    $kook = new Kook(_E('KOOK_TOKEN'));
    $card = $kook->getCardMessage(_U('notify.card.title'), [
        [_U('notify.card.field.service'), $name],
        [_U('notify.card.field.status'), $status],
        [_U('notify.card.field.reason'), $reason ?? _U('notify.reason.none')],
    ], 2);
    $result = $kook->sendGroupMsg(_E('KOOK_CHANNEL'), $card, 10);
    // PrintLog($result);
}

function SendDingTalkMsg($name, $status, $reason = null) {
    $dingtalk = new DingTalk(_E('DINGTALK_TOKEN'), _E('DINGTALK_SECRET'));
    $result = $dingtalk->sendMarkdownMessage(_U('notify.dingtalk.title'), _UF('notify.dingtalk.content', $name, $status, $reason ?? _U('notify.reason.none')));
    // PrintLog($result);
}

function SendWeComMsg($name, $status, $reason = null) {
    $wecom = new WeCom(_E('WECOM_KEY'));
    $result = $wecom->sendMessage([
        "msgtype" => "markdown",
        "markdown" => [
            "content" => _UF('notify.wecom.content', $name, $status, $reason ?? _U('notify.reason.none')),
        ],
    ]);
}

function IcmpPing($host) {
    $package = hex2bin("080000005243430001");
    for($i = strlen($package); $i < 64; $i++) {
        $package .= chr(0);
    }
    $tmp = unpack("n*", $package);
    $sum = array_sum($tmp);
    $sum = ($sum >> 16) + ($sum & 0xFFFF);
    $sum = $sum + ($sum >> 16);
    $sum = ~ $sum;
    $checksum   = pack("n*", $sum);
    $package[2] = $checksum[0];
    $package[3] = $checksum[1];
    $socket     = socket_create(AF_INET, SOCK_RAW, getprotobyname('icmp'));
    $start      = microtime(true);
    socket_sendto($socket, $package, strlen($package), 0, $host, 0);
    $read   = array($socket);
    $write  = null;
    $except = null;
    $select = socket_select($read, $write, $except, 5);
    $error  = null;
    if ($select === false) {
        $error = 'Failed to create socket: ' . socket_strerror(socket_last_error());
        socket_close($socket);
    } else if($select === 0) {
        $error = "Request timeout";
        socket_close($socket);
    }
    if($error !== null) {
        return $error;
    }
    socket_recvfrom($socket, $recv, 65535, 0, $host, $port);
    $end      = microtime(true);
    $recv     = unpack("C*", $recv);
    $length   = count($recv) - 20;
    $ttl      = $recv[9];
    $seq      = $recv[28];
    $duration = round(($end - $start) * 1000,3);
    socket_close($socket);
    return [
        'length' => $length,
        'host'   => $host,
        'seq'    => $seq,
        'ttl'    => $ttl,
        'time'   => $duration,
    ];
}

function CheckHttpService($url, $status, $response, $extra) {
    $errLvl = error_reporting(0);
    $curl = curl_init();
    curl_setopt($curl, CURLOPT_URL, $url);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, _E('TIMEOUT_SEC'));
    curl_setopt($curl, CURLOPT_TIMEOUT, _E('TIMEOUT_SEC'));
    curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, $extra['ssl_verify'] ?? false);
    curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, $extra['ssl_verify'] ? 2 : 0);
    curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $extra['method'] ?? 'GET');
    curl_setopt($curl, CURLOPT_POSTFIELDS, $extra['data'] ?? '');
    curl_setopt($curl, CURLOPT_HTTPHEADER, $extra['headers'] ?? []);
    $result = curl_exec($curl);
    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    error_reporting($errLvl);
    if($status && $httpCode != $status) {
        PrintLog("HTTP status code error: {$httpCode} ({$url}), expected {$status}");
        return ["success" => false, "reason" => "HTTP status code error: {$httpCode}, expected {$status}"];
    }
    if(!empty($response) && strpos($result, $response) === false) {
        PrintLog("HTTP response error: {$response} ({$url}), expected {$response}");
        return ["success" => false, "reason" => "HTTP response error: {$response}, expected {$response}"];
    }
    return ["success" => true];
}

function CheckTcpService($host, $port) {
    $fp = @fsockopen($host, $port, $errno, $errstr, _E('TIMEOUT_SEC'));
    if(!$fp) {
        return ["success" => false, "reason" => $errstr];
    }
    fclose($fp);
    return ["success" => true];
}

function CheckUdpService($host, $port) {
    $fp = @fsockopen("udp://{$host}", $port, $errno, $errstr, _E('TIMEOUT_SEC'));
    if(!$fp) {
        return ["success" => false, "reason" => $errstr];
    }
    fclose($fp);
    return ["success" => true];
}

function CheckIcmpService($host) {
    $result = IcmpPing($host);
    if (is_string($result)) {
        return ["success" => false, "reason" => $result];
    }
    return ["success" => true];
}

function PrintLog() {
    $args = func_get_args();
    $str = implode(' ', $args);
    echo sprintf('[%s] %s', date('Y-m-d H:i:s'), $str) . PHP_EOL;
}

function GetSiteConfig() {
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM `config`');
    $stmt->execute();
    $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $config = [];
    foreach($result as $row) {
        $config[$row['key']] = $row['value'];
    }
    return $config;
}

function GetUserByUsername($username) {
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM `users` WHERE `username` = ?');
    $stmt->execute([$username]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    return $result;
}

function GetUserById($id) {
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM `users` WHERE `id` = ?');
    $stmt->execute([$id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    return $result;
}

function GetUserByEmail($email) {
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM `users` WHERE `email` = ?');
    $stmt->execute([$email]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    return $result;
}

function GetServices() {
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM `services`');
    $stmt->execute();
    $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $services = [];
    foreach($result as $row) {
        $row['extra'] = json_decode($row['extra'], true) ?: [];
        $services[] = $row;
    }
    return $services;
}

function GenerateSalt() {
    return bin2hex(random_bytes(16));
}

function CreateService($data) {
    global $pdo;
    if (!isset($data['name']) || empty($data['name'])) {
        return ['code' => 403, 'message' => _U('error.name.required')];
    }
    if (mb_strlen($data['name']) > 64) {
        return ['code' => 403, 'message' => _U('error.name.length')];
    }
    if ($data['type'] == 'tcp' || $data['type'] == 'udp') {
        if (!isset($data['port'])) {
            return ['code' => 403, 'message' => _U('error.port.required')];
        }
        $port = Intval($data['port']);
        if (!$port) {
            return ['code' => 403, 'message' => _U('error.port.number')];
        }
        if ($port < 1 || $port > 65535) {
            return ['code' => 403, 'message' => _U('error.port.range')];
        }
    } else if ($data['type'] == 'http') {
        if (isset($data['status']) && !empty($data['status'])) {
            $status = Intval($data['status']);
            if (!$status) {
                return ['code' => 403, 'message' => _U('error.status.number')];
            }
            if ($status < 100 || $status > 599) {
                return ['code' => 403, 'message' => _U('error.status.range')];
            }
        }
        if (isset($data['response'])) {
            if (mb_strlen($data['response']) > 1024) {
                return ['code' => 403, 'message' => _U('error.response.length')];
            }
        }
    } else if ($data['type'] !== 'icmp') {
        return ['code' => 403, 'message' => _U('error.type.invalid')];
    }
    $headers = [];
    if (isset($data['headers']) && !empty($data['headers'])) {
        $exp = explode("\n", $data['headers']);
        foreach($exp as $header) {
            $headers[] = trim($header);
        }
    }
    $name = $data['name'];
    $type = $data['type'];
    $host = $data['host'];
    $port = isset($data['port']) && !empty($data['port']) ? Intval($data['port']) : 0;
    $status = isset($data['status']) && !empty($data['status']) ? Intval($data['status']) : null;
    $response = isset($data['response']) && !empty($data['response']) ? $data['response'] : '';
    $stmt = $pdo->prepare('INSERT INTO `services` (`name`, `type`, `host`, `port`, `status`, `response`, `extra`) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $name,
        $type,
        $host,
        $port,
        $status,
        $response,
        json_encode([
            'ssl_verify' => $data['ssl_verify'] ?? false,
            'method'     => $data['method'] ?? 'GET',
            'data'       => $data['data'] ?? '',
            'headers'    => $headers,
        ]),
    ]);
    return ['code' => 200, 'message' => _U('success.service.created')];
}

function EditService($data) {
    global $pdo;
    if (!isset($data['id']) || empty($data['id'])) {
        return ['code' => 403, 'message' => _U('error.id.required')];
    }
    $id = Intval($data['id']);
    if (!$id) {
        return ['code' => 403, 'message' => _U('error.id.number')];
    }
    $stmt = $pdo->prepare('SELECT * FROM `services` WHERE `id` = ?');
    $stmt->execute([$id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result === false) {
        return ['code' => 403, 'message' => _U('error.id.notexist')];
    }
    if (!isset($data['name']) || empty($data['name'])) {
        return ['code' => 403, 'message' => _U('error.name.required')];
    }
    if (mb_strlen($data['name']) > 64) {
        return ['code' => 403, 'message' => _U('error.name.length')];
    }
    if ($data['type'] == 'tcp' || $data['type'] == 'udp') {
        if (!isset($data['port'])) {
            return ['code' => 403, 'message' => _U('error.port.required')];
        }
        $port = Intval($data['port']);
        if (!$port) {
            return ['code' => 403, 'message' => _U('error.port.number')];
        }
        if ($port < 1 || $port > 65535) {
            return ['code' => 403, 'message' => _U('error.port.range')];
        }
    } else if ($data['type'] == 'http') {
        if (isset($data['status']) && !empty($data['status'])) {
            $status = Intval($data['status']);
            if (!$status) {
                return ['code' => 403, 'message' => _U('error.status.number')];
            }
            if ($status < 100 || $status > 599) {
                return ['code' => 403, 'message' => _U('error.status.range')];
            }
        }
        if (isset($data['response'])) {
            if (mb_strlen($data['response']) > 1024) {
                return ['code' => 403, 'message' => _U('error.response.length')];
            }
        }
    } else if ($data['type'] !== 'icmp') {
        return ['code' => 403, 'message' => _U('error.type.invalid')];
    }
    $headers = [];
    if (isset($data['headers']) && !empty($data['headers'])) {
        $exp = explode("\n", $data['headers']);
        foreach($exp as $header) {
            $headers[] = trim($header);
        }
    }
    $name = $data['name'];
    $type = $data['type'];
    $host = $data['host'];
    $port = isset($data['port']) && !empty($data['port']) ? Intval($data['port']) : 0;
    $status = isset($data['status']) && !empty($data['status']) ? Intval($data['status']) : null;
    $response = isset($data['response']) && !empty($data['response']) ? $data['response'] : '';
    $stmt = $pdo->prepare('UPDATE `services` SET `name` = ?, `type` = ?, `host` = ?, `port` = ?, `status` = ?, `response` = ?, `extra` = ? WHERE `id` = ?');
    $stmt->execute([
        $name,
        $type,
        $host,
        $port,
        $status,
        $response,
        json_encode([
            'ssl_verify' => $data['ssl_verify'] ?? false,
            'method'     => $data['method'] ?? 'GET',
            'data'       => $data['data'] ?? '',
            'headers'    => $headers,
        ]),
        $id,
    ]);
    return ['code' => 200, 'message' => _U('success.service.updated')];
}

function DeleteService($id) {
    global $pdo;
    $stmt = $pdo->prepare('DELETE FROM `services` WHERE `id` = ?');
    $stmt->execute([$id]);
    $stmt = $pdo->prepare('DELETE FROM `status` WHERE `service` = ?');
    $stmt->execute([$id]);
    return ['code' => 200, 'message' => _U('success.service.deleted')];
}

function StartSession() {
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.use_strict_mode', '1');
        $isHttps = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => $isHttps,
        ]);
        session_start();
    }
}

function _C($key, $default = null) {
    global $config;
    if($config === null) {
        $config = GetSiteConfig();
    }
    return isset($config[$key]) ? $config[$key] : $default;
}

function _CE($key, $default = null) {
    $value = _C($key, $default);
    echo htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function _U($name) {
    global $locale;
    return $locale[_E('LOCALE')][$name] ?? $name;
}

function _UE($name) {
    $value = _U($name);
    echo $value;
}

function _UF() {
    $args = func_get_args();
    $name = array_shift($args);
    $value = _U($name);
    return vsprintf($value, $args);
}

function _UFE() {
    $args = func_get_args();
    $value = call_user_func_array('_UF', $args);
    echo $value;
}

function _E($key) {
    if (isset($_ENV[$key])) {
        return $_ENV[$key];
    } else {
        return getenv($key) ?: constant($key);
    }
}