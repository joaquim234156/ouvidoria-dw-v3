<?php
/**
 * DIAGNOSTICO-APAGAR-DEPOIS.php
 *
 * Arquivo temporário só para descobrir o que o PHP está realmente
 * enxergando no seu config.php agora. Coloque este arquivo na MESMA
 * pasta do login.html / manifestacao.html (a raiz do projeto) e abra
 * no navegador:
 *
 *   http://localhost/ouvidoria/ouvidoria-dw-v3/DIAGNOSTICO-APAGAR-DEPOIS.php
 *
 * IMPORTANTE: apague este arquivo depois de usar — ele mostra
 * informação de configuração que não deve ficar público.
 */

$caminhoConfig = __DIR__ . '/config.php';

echo '<pre style="font-family:monospace;font-size:14px;padding:20px">';

echo "1) O arquivo config.php existe neste caminho?\n";
echo "   " . $caminhoConfig . "\n";
echo "   => " . (file_exists($caminhoConfig) ? "SIM, encontrado." : "NÃO ENCONTRADO — esse é o problema!") . "\n\n";

if (file_exists($caminhoConfig)) {
    echo "2) Data da última modificação desse arquivo:\n";
    echo "   => " . date('d/m/Y H:i:s', filemtime($caminhoConfig)) . "\n";
    echo "   (confira se bate com a hora em que você salvou a edição)\n\n";

    require $caminhoConfig;

    echo "3) Valor de APP_URL que o PHP carregou agora mesmo:\n";
    echo "   => " . (defined('APP_URL') ? "'" . APP_URL . "'" : 'NÃO DEFINIDO') . "\n\n";

    echo "4) Valor de APP_ENV:\n";
    echo "   => " . (defined('APP_ENV') ? APP_ENV : 'NÃO DEFINIDO') . "\n\n";

    echo "5) Link que seria montado agora para o e-mail de redefinição:\n";
    $baseUrl = (defined('APP_URL') && APP_URL !== '') ? rtrim(APP_URL, '/') : '';
    echo "   => " . $baseUrl . "/redefinir-senha.html?token=EXEMPLO&uid=1\n";
} else {
    echo "Crie o config.php nessa pasta (copie de config.example.php) antes de continuar.\n";
}

echo '</pre>';
