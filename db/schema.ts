import { mysqlTable, int, varchar, text, longtext, timestamp, date, json } from "drizzle-orm/mysql-core";

export const status = mysqlTable("status", {
  id: int("id").autoincrement().primaryKey(),
  nome: varchar("nome", { length: 50 }).notNull().unique(), // Adicionado .unique()
  ordem: int("ordem").notNull(),
});

export const veiculos = mysqlTable("veiculos", {
  id: int("id").autoincrement().primaryKey(),
  placa: varchar("placa", { length: 10 }).notNull(),
  modelo: varchar("modelo", { length: 100 }).notNull(),
  cliente: varchar("cliente", { length: 150 }).notNull(),
  data_entrada: date("data_entrada", { mode: "string" }).notNull(),
  data_prevista_entrega: date("data_prevista_entrega", { mode: "string" }),
  status_id: int("status_id").notNull().references(() => status.id),
  observacoes: text("observacoes"),
  created_at: timestamp("created_at", { mode: "date" }).notNull().defaultNow(),
  updated_at: timestamp("updated_at", { mode: "date" }).notNull().defaultNow(),
});

export const fotos = mysqlTable("fotos", {
  id: int("id").autoincrement().primaryKey(),
  veiculo_id: int("veiculo_id").notNull().references(() => veiculos.id, { onDelete: "cascade" }),
  url: varchar("url", { length: 255 }).notNull(),
  conteudo: longtext("conteudo").notNull(),
  created_at: timestamp("created_at", { mode: "date" }).notNull().defaultNow(),
});

export const checklistTecnico = mysqlTable("checklist_tecnico", {
  id: int("id").autoincrement().primaryKey(),
  veiculo_id: int("veiculo_id").notNull().unique().references(() => veiculos.id, { onDelete: "cascade" }),
  itens: json("itens").$type<Record<string, boolean>>().notNull(),
  created_at: timestamp("created_at", { mode: "date" }).notNull().defaultNow(),
  updated_at: timestamp("updated_at", { mode: "date" }).notNull().defaultNow(),
});
