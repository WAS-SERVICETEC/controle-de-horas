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

    // Horas extras da folha (Domínio): o script do servidor Apoio envia para api_folha.php com esta chave.
    // Gere uma chave longa (ex.: 40 letras e números) e coloque a MESMA no script Perl. Nunca vai para o Git.
    'folha_chave' => '',
    'folha_empresa' => 58,

    // Fuso horário usado para datas e horários
    'fuso' => 'America/Sao_Paulo',
];
