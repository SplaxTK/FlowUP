<?php
$siteUrl = $siteUrl ?? '';
$flowupSessionSettings = $_SESSION['flowup_settings'] ?? [];
$flowupSessionSettingsJson = json_encode(
    $flowupSessionSettings,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);
if ($flowupSessionSettingsJson === false) {
    $flowupSessionSettingsJson = '{}';
}
?>
<!DOCTYPE html>
<html lang="pt-BR" class="<?php echo basename($_SERVER['SCRIPT_NAME'] ?? '') === 'cadastro.php' ? 'tema-claro-fixo' : ''; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle ?? 'FlowUp', ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars($siteUrl, ENT_QUOTES, 'UTF-8'); ?>/assets/img/flowUp02.png">
    <link rel="manifest" href="<?php echo htmlspecialchars($siteUrl, ENT_QUOTES, 'UTF-8'); ?>/manifest.webmanifest">
    <script>document.documentElement.classList.add('flowup-loading');</script>
    
    <script>
        (function () {
            const storageKey = 'flowup_preferences';
            const defaults = {
                tema: 'claro',
                cor: 'azul',
                densidade: 'normal',
                fonte: 'media',
                negrito: false,
                calendario: true,
                tarefas: true,
                resumo: true,
                planejamento: true,
                clima: true,
                pontos: true,
                idioma: 'pt-br',
                notificacaoTarefas: true,
                notificacaoMetas: true,
                notificacaoMimos: true,
                formatoData: 'br'
            };
            const sessionSettings = <?php echo $flowupSessionSettingsJson; ?>;
            const validThemes = ['claro', 'escuro'];
            const validColors = ['azul', 'roxo', 'verde', 'laranja', 'ciano', 'ceu', 'turquesa', 'esmeralda', 'lima', 'amarelo', 'ambar', 'vermelho', 'rosa', 'pink', 'fucsia', 'indigo', 'branco', 'prata', 'grafite', 'preto'];
            const validDensities = ['compacta', 'normal', 'espacosa'];
            const validFontSizes = ['pequena', 'media', 'grande'];
            let consented = document.cookie.split(';').some(function (value) {
                return value.trim() === 'flowup_consent=accepted';
            });

            function sanitize(value) {
                const source = value && typeof value === 'object' ? value : {};
                return {
                    tema: validThemes.includes(source.tema) ? source.tema : defaults.tema,
                    cor: validColors.includes(source.cor) ? source.cor : defaults.cor,
                    densidade: validDensities.includes(source.densidade) ? source.densidade : defaults.densidade,
                    fonte: validFontSizes.includes(source.fonte) ? source.fonte : defaults.fonte,
                    negrito: typeof source.negrito === 'boolean' ? source.negrito : defaults.negrito,
                    calendario: typeof source.calendario === 'boolean' ? source.calendario : defaults.calendario,
                    tarefas: typeof source.tarefas === 'boolean' ? source.tarefas : defaults.tarefas,
                    resumo: typeof source.resumo === 'boolean' ? source.resumo : defaults.resumo,
                    planejamento: typeof source.planejamento === 'boolean' ? source.planejamento : defaults.planejamento,
                    clima: typeof source.clima === 'boolean' ? source.clima : defaults.clima,
                    pontos: typeof source.pontos === 'boolean' ? source.pontos : defaults.pontos,
                    idioma: ['pt-br', 'en'].includes(source.idioma) ? source.idioma : defaults.idioma,
                    notificacaoTarefas: typeof source.notificacaoTarefas === 'boolean' ? source.notificacaoTarefas : defaults.notificacaoTarefas,
                    notificacaoMetas: typeof source.notificacaoMetas === 'boolean' ? source.notificacaoMetas : defaults.notificacaoMetas,
                    notificacaoMimos: typeof source.notificacaoMimos === 'boolean' ? source.notificacaoMimos : defaults.notificacaoMimos,
                    formatoData: ['br', 'us'].includes(source.formatoData) ? source.formatoData : defaults.formatoData
                };
            }

            let preferences = sanitize(Object.assign({}, defaults, sessionSettings));
            if (consented) {
                try {
                    const stored = localStorage.getItem(storageKey);
                    if (stored !== null) {
                        preferences = sanitize(Object.assign({}, JSON.parse(stored), sessionSettings));
                    }
                } catch (error) {
                    console.error('Não foi possível ler as preferências locais do FlowUp.', error);
                }
            } else {
                try {
                    localStorage.removeItem(storageKey);
                } catch (error) {
                    console.error('Não foi possível remover preferências locais sem consentimento.', error);
                }
            }

            function apply(value) {
                const activePreferences = value ? sanitize(value) : preferences;
                const root = document.documentElement;
                const pagePreferences = root.classList.contains('tema-claro-fixo')
                    ? Object.assign({}, activePreferences, { tema: 'claro' })
                    : activePreferences;
                root.dataset.tema = pagePreferences.tema;
                root.dataset.cor = activePreferences.cor;
                root.dataset.densidade = activePreferences.densidade;
                root.dataset.fonte = activePreferences.fonte;
                root.dataset.negrito = activePreferences.negrito ? 'true' : 'false';
                root.dataset.idioma = activePreferences.idioma;
                root.dataset.formatoData = activePreferences.formatoData;
                if (document.body) {
                    document.body.classList.toggle('escuro', pagePreferences.tema === 'escuro');
                    document.body.classList.toggle('texto-negrito', activePreferences.negrito);
                }
            }

            function save(value) {
                const next = sanitize(value);
                if (consented) {
                    localStorage.setItem(storageKey, JSON.stringify(next));
                }
                preferences = next;
                apply();
                return get();
            }

            function get() {
                return Object.assign({}, preferences);
            }

            function setConsent(value) {
                if (value) {
                    localStorage.setItem(storageKey, JSON.stringify(preferences));
                    consented = true;
                } else {
                    consented = false;
                    localStorage.removeItem(storageKey);
                }
            }

            apply();
            if (!document.body) {
                const observer = new MutationObserver(function () {
                    if (document.body) {
                        apply();
                        observer.disconnect();
                    }
                });
                observer.observe(document.documentElement, { childList: true });
            }

            window.FlowUpPrefs = Object.freeze({
                defaults: Object.freeze(Object.assign({}, defaults)),
                get: get,
                save: save,
                setConsent: setConsent,
                hasConsent: function () {
                    return consented;
                },
                reset: function () {
                    return save(defaults);
                },
                apply: apply
            });
        })();

    </script>

    <link rel="stylesheet" href="<?php echo htmlspecialchars($siteUrl, ENT_QUOTES, 'UTF-8'); ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($siteUrl, ENT_QUOTES, 'UTF-8'); ?>/assets/css/layout.css">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($siteUrl, ENT_QUOTES, 'UTF-8'); ?>/assets/css/componentes.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/componentes.css'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($siteUrl, ENT_QUOTES, 'UTF-8'); ?>/assets/css/paginas.css">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($siteUrl, ENT_QUOTES, 'UTF-8'); ?>/assets/css/tema-escuro.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/tema-escuro.css'); ?>">

    <?php
        $calendarCssPath = __DIR__ . '/../assets/css/calendar.css';

        if (
            basename($_SERVER['SCRIPT_NAME'] ?? '') === 'calendario.php'
            && is_file($calendarCssPath)
        ):
    ?>
    <link rel="stylesheet" href="<?php echo htmlspecialchars($siteUrl, ENT_QUOTES, 'UTF-8'); ?>/assets/css/calendar.css?v=<?php echo filemtime($calendarCssPath); ?>">
    <?php endif; ?>

    <link rel="stylesheet" href="<?php echo htmlspecialchars($siteUrl, ENT_QUOTES, 'UTF-8'); ?>/assets/css/responsivo.css">

    <script src="<?php echo htmlspecialchars($siteUrl, ENT_QUOTES, 'UTF-8'); ?>/assets/js/date-format.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/date-format.js'); ?>" defer></script>
    <script src="<?php echo htmlspecialchars($siteUrl, ENT_QUOTES, 'UTF-8'); ?>/assets/js/script.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/script.js'); ?>" defer></script>
</head>