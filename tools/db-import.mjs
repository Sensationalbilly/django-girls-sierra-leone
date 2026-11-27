// Imports the full database (structure + demo data) into a hosted MySQL database.
// Usage:  DATABASE_URL="mysql://user:pass@host:4000/django_girls_portal" node db-import.mjs [--ssl] [file.sql]
// Works on MySQL 8, TiDB Cloud and Aiven. The dump was written for MariaDB/XAMPP, so this:
//  - skips CREATE DATABASE / USE (the hosted database is already chosen in the URL),
//  - rewrites "ADD COLUMN/INDEX IF NOT EXISTS" (MariaDB only) and ignores "already exists" errors.
import mysql from 'mysql2/promise';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const here = path.dirname(fileURLToPath(import.meta.url));
const args = process.argv.slice(2);
const file = args.find(a => !a.startsWith('--')) ?? path.join(here, '..', 'database', 'django_girls_portal_full.sql');
const url = process.env.DATABASE_URL;
if (!url) { console.error('Set DATABASE_URL first.'); process.exit(1); }
const u = new URL(url);
const ssl = args.includes('--ssl') || /ssl/i.test(u.search) || process.env.DB_SSL === '1';

// Split on ; at the end of a statement, respecting quotes and comments.
function split(sql) {
  const out = []; let cur = ''; let q = null;
  for (let i = 0; i < sql.length; i++) {
    const c = sql[i], n = sql[i + 1];
    if (!q && c === '-' && n === '-') { while (i < sql.length && sql[i] !== '\n') i++; cur += '\n'; continue; }
    if (!q && c === '/' && n === '*') { i = sql.indexOf('*/', i + 2) + 1; continue; }
    if (q) {
      cur += c;
      if (c === '\\') { cur += sql[++i]; continue; }
      if (c === q) { if (n === q) { cur += sql[++i]; continue; } q = null; }
      continue;
    }
    if (c === "'" || c === '"' || c === '`') { q = c; cur += c; continue; }
    if (c === ';') { if (cur.trim()) out.push(cur.trim()); cur = ''; continue; }
    cur += c;
  }
  if (cur.trim()) out.push(cur.trim());
  return out;
}

const conn = await mysql.createConnection({
  host: u.hostname, port: Number(u.port || 3306), user: decodeURIComponent(u.username),
  password: decodeURIComponent(u.password), database: u.pathname.replace(/^\//, '') || undefined,
  ssl: ssl ? { minVersion: 'TLSv1.2', rejectUnauthorized: true } : undefined,
  multipleStatements: false, timezone: 'Z',
});
await conn.query("SET time_zone = '+00:00'");

const IGNORE = new Set(['ER_DUP_FIELDNAME', 'ER_DUP_KEYNAME', 'ER_TABLE_EXISTS_ERROR', 'ER_DUP_ENTRY']);
let ran = 0, skipped = 0;
for (let stmt of split(readFileSync(file, 'utf8'))) {
  if (/^(CREATE DATABASE|USE)\b/i.test(stmt)) continue;
  stmt = stmt.replace(/\bADD (COLUMN|INDEX) IF NOT EXISTS\b/gi, 'ADD $1').replace(/\bdjango_girls_portal\./g, '');
  try { await conn.query(stmt); ran++; }
  catch (e) {
    if (IGNORE.has(e.code)) { skipped++; continue; }
    console.error(`\nFailed (${e.code}): ${e.message}\n${stmt.slice(0, 300)}…`);
    await conn.end(); process.exit(1);
  }
}
const [[{ users }]] = await conn.query('SELECT COUNT(*) users FROM users');
const [tables] = await conn.query('SHOW TABLES');
console.log(`Done: ${ran} statements run, ${skipped} skipped as already present. ${tables.length} tables, ${users} users.`);
await conn.end();
