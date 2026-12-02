<?php
/**
 * CONFIGURAÇÃO DO SERVIDOR
 * ---------------------------------------------------------------
 * Preencha com os dados do banco criado no hPanel da Hostinger
 * (Bancos de Dados > Gerenciamento). Os demais ajustes (nome do
 * evento, chave Pix, etc.) são feitos no painel do administrador.
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'u000000000_corrida');   // nome do banco
define('DB_USER', 'u000000000_corrida');   // usuário do banco
define('DB_PASS', 'COLOQUE_A_SENHA_AQUI'); // senha do banco

// Endereço do site, sem barra no final. Ex.: https://corridadapadroeira.com.br
// Se o sistema estiver numa subpasta: https://seudominio.com.br/corrida
define('BASE_URL', 'https://seudominio.com.br');

define('APP_TIMEZONE', 'America/Fortaleza');

// Deixe false em produção. Coloque true apenas para ver erros durante a instalação.
define('APP_DEBUG', false);
