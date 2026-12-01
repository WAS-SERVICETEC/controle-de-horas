<?php
// Copie este arquivo para config.php (na mesma pasta) e preencha com os dados do Plesk.
// O config.php NUNCA vai para o Git (está no .gitignore).
return [
    'db_host' => 'localhost',
    'db_nome' => 'controle_horas',
    'db_usuario' => 'controle_horas',
    'db_senha' => 'troque-esta-senha',

    // Nome que aparece no topo das páginas
    'app_nome' => 'Controle de Horas',

    // Fuso horário usado para datas e horários
    'fuso' => 'America/Sao_Paulo',
];
