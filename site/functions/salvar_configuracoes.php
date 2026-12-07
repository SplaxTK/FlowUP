<?php
session_start();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../configuracoes.php");
    exit;
}

$requisicaoAjax = strtolower($_SERVER["HTTP_X_REQUESTED_WITH"] ?? "") === "xmlhttprequest";

function responderConfiguracoes(bool $sucesso, string $mensagem, array $dados = [], int $status = 200): void
{
    global $requisicaoAjax;

    if ($requisicaoAjax) {
        http_response_code($status);
        header("Content-Type: application/json; charset=utf-8");
        header("Cache-Control: no-store");
        echo json_encode([
            "ok" => $sucesso,
            "mensagem" => $mensagem,
            "dados" => $dados
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!$sucesso) {
        $erro = $dados["erro"] ?? "1";
        header("Location: ../configuracoes.php?erro=" . urlencode($erro));
        exit;
    }

    header("Location: ../configuracoes.php?sucesso=1");
    exit;
}


/*
 * Recebe os dados do formulário.
 */

$usuarioValue = $_POST["usuario"] ?? "";
$emailValue = $_POST["email"] ?? "";
$usuario = is_string($usuarioValue) ? trim($usuarioValue) : "";
$email = is_string($emailValue) ? trim($emailValue) : "";
$idioma = $_POST["idioma"] ?? "";
$formatoData = $_POST["formatoData"] ?? "";
$notificacaoTarefasValue = $_POST["notificacaoTarefas"] ?? "0";
$notificacaoMetasValue = $_POST["notificacaoMetas"] ?? "0";
$notificacaoMimosValue = $_POST["notificacaoMimos"] ?? "0";
$notificacaoTarefas = $notificacaoTarefasValue === "1";
$notificacaoMetas = $notificacaoMetasValue === "1";
$notificacaoMimos = $notificacaoMimosValue === "1";


/*
 * Validação básica.
 */

if ($usuario === "" || $email === "" || empty($_SESSION['user_id'])) {
    responderConfiguracoes(false, "Preencha os dados da conta.", ["erro" => "1"], 422);
}


/*
 * Validação do e-mail.
 */

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    responderConfiguracoes(false, "Informe um endereço de e-mail válido.", ["erro" => "email"], 422);
}

if (
    !in_array($idioma, ["pt-br", "en"], true)
    || !in_array($formatoData, ["br", "us"], true)
    || !in_array($notificacaoTarefasValue, ["0", "1"], true)
    || !in_array($notificacaoMetasValue, ["0", "1"], true)
    || !in_array($notificacaoMimosValue, ["0", "1"], true)
) {
    responderConfiguracoes(false, "Revise o idioma e o formato de data selecionados.", ["erro" => "preferencias"], 422);
}


require_once __DIR__ . '/../config/config.php';

try {
    $stmt = $pdo->prepare('UPDATE usuarios SET usuario = :usuario, email = :email WHERE id = :id');
    $stmt->execute(['usuario' => $usuario, 'email' => $email, 'id' => $_SESSION['user_id']]);

    } catch (Throwable $erro) {
    error_log('Falha ao salvar configurações da conta: ' . $erro->getMessage());
    responderConfiguracoes(false, "Não foi possível salvar as configurações.", ["erro" => "1"], 500);
}

$_SESSION['user_username'] = $usuario;
$_SESSION['user_email'] = $email;
$_SESSION['flowup_settings'] = array_merge(is_array($_SESSION['flowup_settings'] ?? null) ? $_SESSION['flowup_settings'] : [], [
    'idioma' => $idioma,
    'formatoData' => $formatoData,
    'notificacaoTarefas' => $notificacaoTarefas,
    'notificacaoMetas' => $notificacaoMetas,
    'notificacaoMimos' => $notificacaoMimos
]);


/*
 * Retorna para configurações.
 */
responderConfiguracoes(true, "Configurações salvas com sucesso.", [
    "usuario" => $usuario,
    "email" => $email,
    "idioma" => $idioma,
    "formatoData" => $formatoData,
    "notificacaoTarefas" => $notificacaoTarefas,
    "notificacaoMetas" => $notificacaoMetas,
    "notificacaoMimos" => $notificacaoMimos
]);

?>