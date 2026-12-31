<?php
// Recebe o formulário da isca, grava backup em CSV e repassa ao GHL.
// ===== CONFIGURAR =====
$GHL_WEBHOOK = '';            // URL do "Inbound Webhook" do GHL (Automation > Workflow > Trigger Inbound Webhook)
$TAG         = 'isca-webinario';   // etiqueta do lead
$OBRIGADO    = 'obrigado.html';
// ======================

function campo($k, $max = 200) { return isset($_POST[$k]) ? mb_substr(trim(strip_tags($_POST[$k])), 0, $max) : ''; }

$querJson = (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
         || isset($_SERVER['HTTP_X_REQUESTED_WITH']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || campo('site') !== '') { // 'site' = campo-isca anti-robô
  if ($querJson) { header('Content-Type: application/json'); echo '{"ok":false}'; exit; }
  header('Location: ./'); exit;
}

$nome  = campo('nome', 120);
$email = filter_var(campo('email', 160), FILTER_VALIDATE_EMAIL) ?: '';
$zap   = preg_replace('/\D+/', '', campo('whatsapp', 30));
if ($zap !== '' && strlen($zap) <= 11) $zap = '55' . $zap;
$tag   = campo('tag', 60) ?: $TAG;
// respostas extras (quiz etc.)
$extra = campo('respostas', 2000);

if ($nome === '' || ($email === '' && strlen($zap) < 12)) {
  if ($querJson) { header('Content-Type: application/json'); http_response_code(400); echo '{"ok":false,"erro":"dados"}'; exit; }
  header('Location: ./?erro=1'); exit;
}

$lead = [
  'data'         => date('c'),
  'nome'         => $nome,
  'email'        => $email,
  'whatsapp'     => $zap ? '+' . $zap : '',
  'tag'          => $tag,
  'origem'       => campo('origem', 100) ?: basename(__DIR__),
  'utm_source'   => campo('utm_source'),
  'utm_medium'   => campo('utm_medium'),
  'utm_campaign' => campo('utm_campaign'),
  'utm_content'  => campo('utm_content'),
  'utm_term'     => campo('utm_term'),
  'fbclid'       => campo('fbclid', 300),
  'event_id'     => campo('event_id', 80),
  'respostas'    => $extra,
  'ip'           => $_SERVER['REMOTE_ADDR'] ?? '',
];

// 1) backup local (pasta dados/ bloqueada por .htaccess)
$dir = __DIR__ . '/dados';
if (!is_dir($dir)) @mkdir($dir, 0750);
$arq = $dir . '/leads.csv';
$novo = !file_exists($arq);
if ($fp = @fopen($arq, 'a')) {
  if (flock($fp, LOCK_EX)) {
    if ($novo) fputcsv($fp, array_keys($lead));
    fputcsv($fp, array_values($lead));
    flock($fp, LOCK_UN);
  }
  fclose($fp);
}

// 2) repasse ao GHL
if ($GHL_WEBHOOK !== '' && function_exists('curl_init')) {
  $payload = $lead;
  $payload['first_name'] = explode(' ', $nome)[0];
  $payload['phone'] = $lead['whatsapp'];
  $payload['tags'] = [$tag];
  $ch = curl_init($GHL_WEBHOOK);
  curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 8,
  ]);
  curl_exec($ch);
  curl_close($ch);
}

if ($querJson) { header('Content-Type: application/json'); echo '{"ok":true}'; exit; }
header('Location: ' . $OBRIGADO . '?n=' . rawurlencode(explode(' ', $nome)[0]) . '&e=' . rawurlencode($lead['event_id']));
