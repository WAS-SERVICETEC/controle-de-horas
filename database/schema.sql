-- Controle de Horas: estrutura do banco (MySQL / MariaDB)
-- Rode este arquivo uma vez no phpMyAdmin do Plesk, dentro do banco criado para o sistema.

CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL,
  senha_hash VARCHAR(255) NOT NULL,
  perfil ENUM('gestor','aprovador','admin') NOT NULL DEFAULT 'gestor',
  setor VARCHAR(60) NOT NULL DEFAULT '',
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  trocar_senha TINYINT(1) NOT NULL DEFAULT 0,
  ultimo_login DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_usuarios_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS colaboradores (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  matricula VARCHAR(20) NOT NULL,
  nome VARCHAR(100) NOT NULL,
  setor VARCHAR(60) NOT NULL DEFAULT '',
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_colab_matricula (matricula),
  KEY idx_colab_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS solicitacoes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  gestor_id INT UNSIGNED NOT NULL,
  colaborador_id INT UNSIGNED NULL,
  colaborador VARCHAR(100) NOT NULL,
  matricula VARCHAR(20) NOT NULL DEFAULT '',
  setor VARCHAR(60) NOT NULL DEFAULT '',
  data DATE NOT NULL,
  inicio TIME NOT NULL,
  fim TIME NOT NULL,
  minutos INT UNSIGNED NOT NULL,
  motivo TEXT NOT NULL,
  status ENUM('pendente','aprovada','recusada','cancelada') NOT NULL DEFAULT 'pendente',
  aprovador_id INT UNSIGNED NULL,
  decidido_em DATETIME NULL,
  observacao VARCHAR(300) NOT NULL DEFAULT '',
  excluido_em DATETIME NULL,
  excluido_por INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_solic_status (status),
  KEY idx_solic_data (data),
  KEY idx_solic_gestor (gestor_id),
  KEY idx_solic_colab (colaborador_id),
  CONSTRAINT fk_solic_gestor FOREIGN KEY (gestor_id) REFERENCES usuarios (id),
  CONSTRAINT fk_solic_aprovador FOREIGN KEY (aprovador_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
