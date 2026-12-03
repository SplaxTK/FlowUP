<?php
session_start();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../configuracoes.php");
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

    header(
        "Location: ../configuracoes.php?erro=1"
    );

    exit;
}


/*
 * Validação do e-mail.
 */

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

    header(
        "Location: ../configuracoes.php?erro=email"
    );

    exit;
}

if (
    !in_array($idioma, ["pt-br", "en"], true)
    || !in_array($formatoData, ["br", "us"], true)
    || !in_array($notificacaoTarefasValue, ["0", "1"], true)
    || !in_array($notificacaoMetasValue, ["0", "1"], true)
    || !in_array($notificacaoMimosValue, ["0", "1"], true)
) {
    header("Location: ../configuracoes.php?erro=preferencias");
    exit;
}


require_once __DIR__ . '/../config/config.php';
$stmt = $pdo->prepare('UPDATE usuarios SET usuario = :usuario, email = :email WHERE id = :id');
$stmt->execute(['usuario' => $usuario, 'email' => $email, 'id' => $_SESSION['user_id']]);
$_SESSION['user_username'] = $usuario;
$_SESSION['user_email'] = $email;
$_SESSION['flowup_settings'] = [
    'idioma' => $idioma,
    'formatoData' => $formatoData,
    'notificacaoTarefas' => $notificacaoTarefas,
    'notificacaoMetas' => $notificacaoMetas,
    'notificacaoMimos' => $notificacaoMimos
];


/*
 * Retorna para configurações.
 */

header(
    "Location: ../configuracoes.php?sucesso=1"
);

exit;

?>