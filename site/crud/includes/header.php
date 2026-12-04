<?php
// Valores padrão para evitar avisos de variáveis não definidas.
$secao = $secao ?? '';
$flowupDateFormat = $_SESSION['flowup_settings']['formatoData'] ?? null;
if (!in_array($flowupDateFormat, ['br', 'us'], true)) {
    $flowupDateFormat = null;
}
?>

<!DOCTYPE html>
<html lang="pt-BR"<?php if ($flowupDateFormat !== null): ?> data-formato-data="<?php echo htmlspecialchars($flowupDateFormat, ENT_QUOTES, 'UTF-8'); ?>"<?php endif; ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FlowUP - CRUD</title>
    <link rel="icon" type="image/x-icon" href="./assets/flowUp.png">
    <link rel="stylesheet" href="./assets/style.css">
    <script src="../assets/js/date-format.js?v=<?php echo filemtime(__DIR__ . '/../../assets/js/date-format.js'); ?>" defer></script>
</head>
<body>
    <div class="navbar">
        <div class="navbar-content">
            <h1>FlowUP</h1>
            <div class="nav-links">
                <a href="painel.php?secao=cadastro" class="<?php echo ($secao == 'cadastro') ? 'ativo' : ''; ?>">Cadastro</a>
                <a href="painel.php?secao=tarefas" class="<?php echo ($secao == 'tarefas') ? 'ativo' : ''; ?>">Tarefas</a>
                <a href="painel.php?secao=recompensa" class="<?php echo ($secao == 'recompensa') ? 'ativo' : ''; ?>">Recompensas</a>
            </div>
        </div>
    </div>
    
    <div class="container">
        <?php if (!empty($mensagem)): ?>
            <div class="mensagem <?php echo e($tipo_mensagem); ?>">
                <?php echo e($mensagem); ?>
            </div>
        <?php endif; ?>