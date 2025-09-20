<?php
/**
 * Clinic PRO — ai_chat.php
 * واجهة خلفية لمساعد الذكاء الاصطناعي (Bêta)
 * يعتمد على إعدادات: AI_ENABLED / AI_ENDPOINT / AI_API_KEY في config.php
 */
require_once __DIR__ . '/config.php';
require_login();

header('Content-Type: application/json; charset=utf-8');

// السماح فقط بـ POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'reply' => 'Méthode non autorisée (utilisez POST).'], JSON_UNESCAPED_UNICODE);
    exit;
}

// قراءة JSON
$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'reply' => 'Format JSON invalide.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// استخراج الرسالة
$userMessage = trim((string)($payload['message'] ?? ''));
if ($userMessage === '') {
    echo json_encode(['ok' => false, 'reply' => "Veuillez saisir une question."], JSON_UNESCAPED_UNICODE);
    exit;
}

// حارس بسيط لحجم الرسالة
if (mb_strlen($userMessage) > 4000) {
    $userMessage = mb_substr($userMessage, 0, 4000) . ' …';
}

// منع إرسال بيانات تعريفية (تذكير — لا فحص تلقائي كامل هنا)
$disclaimer = "⚠️ Aide à la décision uniquement — pas de diagnostic/prescription. Évitez d’envoyer des données nominatives.";

// إن لم تكن الخدمة مفعّلة نرجع ردًا تجريبيًا واضحًا
if (!defined('AI_ENABLED') || !AI_ENABLED || empty(AI_ENDPOINT) || empty(AI_API_KEY)) {
    echo json_encode([
        'ok'    => true,
        'reply' => "Assistant IA (démo)\n\n$disclaimer\n\nMessage reçu: \"{$userMessage}\"\n\nPour activer l’IA:\n- Définir AI_ENABLED=true dans config.php\n- Renseigner AI_ENDPOINT et AI_API_KEY."
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * تجهيز الحمولة للمزوّد
 * عدّل البنية حسب مزوّد الـ API لديك (OpenAI-compatible / autre).
 * أدناه مثال عام متوافق مع واجهات chat modernes بأسلوب messages[].
 */
$request = [
    'messages' => [
        [
            'role'    => 'system',
            'content' => "Tu es un assistant clinique d’aide à la décision. 
- Tu ne poses pas de diagnostic et ne prescris pas de traitements.
- Tu proposes des pistes générales (examens complémentaires, red flags, référentiels HAS/WHO).
- Tu encourages à vérifier les protocoles locaux et à exercer le jugement clinique.
- Si la question est administrative (rendez-vous, documents) donne des étapes concrètes."
        ],
        [
            'role'    => 'user',
            'content' => $userMessage
        ],
    ],
    'temperature' => 0.2,
    'max_tokens'  => 600,
];

// إرسال الطلب عبر cURL
$ch = curl_init(AI_ENDPOINT);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . AI_API_KEY,
    ],
    CURLOPT_POSTFIELDS     => json_encode($request, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    CURLOPT_TIMEOUT        => 30,
]);

$response = curl_exec($ch);
$errno    = curl_errno($ch);
$error    = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($errno) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'reply' => "Erreur réseau: $error"], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($httpCode < 200 || $httpCode >= 300 || !$response) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'reply' => "Échec de l’appel IA (HTTP $httpCode). Vérifiez AI_ENDPOINT/AI_API_KEY."], JSON_UNESCAPED_UNICODE);
    exit;
}

// محاولة قراءة الرد — عدّل parsing حسب مزوّدك
$data = json_decode($response, true);
$reply =
    // نمط شائع (OpenAI-compatible)
    $data['choices'][0]['message']['content']
    // بدائل محتملة
    ?? $data['reply']
    ?? $data['output']
    ?? $data['message']
    ?? null;

if (!$reply) {
    $reply = "Réponse reçue, mais je n’ai pas pu l’interpréter. Vérifiez le format de la réponse du fournisseur IA.";
}

// إلحاق تنبيه الأمان في آخر الرد
$reply = trim($reply . "\n\n" . $disclaimer);

// إخراج JSON
echo json_encode(['ok' => true, 'reply' => $reply], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
