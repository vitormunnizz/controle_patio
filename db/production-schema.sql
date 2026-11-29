-- Esquema inicial do JC Pneus para MySQL 8.0+ (Hostinger).
-- Execute uma vez em um banco vazio usando phpMyAdmin ou o painel da hospedagem.
-- Não apaga nem altera o banco PostgreSQL antigo.

CREATE TABLE IF NOT EXISTS status (
  id INT NOT NULL AUTO_INCREMENT,
  nome VARCHAR(50) NOT NULL,
  ordem INT NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY status_nome_unique (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS veiculos (
  id INT NOT NULL AUTO_INCREMENT,
  placa VARCHAR(10) NOT NULL,
  modelo VARCHAR(100) NOT NULL,
  cliente VARCHAR(150) NOT NULL,
  data_entrada DATE NOT NULL,
  data_prevista_entrega DATE NULL,
  status_id INT NOT NULL,
  observacoes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY veiculos_status_id_idx (status_id),
  CONSTRAINT veiculos_status_id_fk FOREIGN KEY (status_id)
    REFERENCES status (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fotos (
  id INT NOT NULL AUTO_INCREMENT,
  veiculo_id INT NOT NULL,
  url VARCHAR(255) NOT NULL,
  conteudo LONGTEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY fotos_veiculo_id_idx (veiculo_id),
  CONSTRAINT fotos_veiculo_id_fk FOREIGN KEY (veiculo_id)
    REFERENCES veiculos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS checklist_tecnico (
  id INT NOT NULL AUTO_INCREMENT,
  veiculo_id INT NOT NULL,
  itens JSON NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY checklist_tecnico_veiculo_id_unique (veiculo_id),
  CONSTRAINT checklist_tecnico_veiculo_id_fk FOREIGN KEY (veiculo_id)
    REFERENCES veiculos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO status (nome, ordem) VALUES
  ('Recebido', 1),
  ('Aguardando orçamento', 2),
  ('Aguardando aprovação', 3),
  ('Aguardando peças', 4),
  ('Em manutenção', 5),
  ('Finalizado', 6),
  ('Aguardando nota fiscal', 7),
  ('Entregue', 8)
ON DUPLICATE KEY UPDATE ordem = VALUES(ordem);
