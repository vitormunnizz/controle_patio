import { drizzle, type MySql2Database } from "drizzle-orm/mysql2";
import mysql from "mysql2/promise";
import * as schema from "./schema";
import * as relations from "./relations";

const schemaCompleto = { ...schema, ...relations };
type Database = MySql2Database<typeof schemaCompleto>;

let database: Database | undefined;

function getDatabase(): Database {
  if (database) return database;

  const connectionString = process.env.DATABASE_URL;
  if (!connectionString) {
    throw new Error("Banco não configurado. Defina DATABASE_URL com a conexão MySQL da hospedagem.");
  }

  const pool = mysql.createPool(connectionString);
  const client = drizzle(pool, { schema: schemaCompleto, mode: "default" });
  database = client;

  return client;
}

// Inicializa o pool só na primeira consulta, não durante a coleta de páginas do build.
export const db = new Proxy({} as Database, {
  get(_target, property) {
    const client = getDatabase();
    const value = Reflect.get(client, property, client);
    return typeof value === "function" ? value.bind(client) : value;
  },
});
