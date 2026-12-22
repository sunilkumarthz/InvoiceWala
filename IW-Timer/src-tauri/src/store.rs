//! Offline store of the timer, in one SQLite file in the app data folder.
//!
//! - `tasks` and `sessions`: every work session is kept here, whether or not the server has it.
//! - `outbox`: entries still to send. A row leaves the outbox only when the server answers
//!   saved, locked or deleted for it; failures and rejections stay and are sent again.
//!   A rejected entry can be corrected or split (`fix_outbox`), moved to another project (`move_outbox`)
//!   or discarded (`discard_outbox`) by hand in History.
//! - `active_timer`: the task being timed, and the start of the run when it is running.
//!
//! Each command runs in one transaction, so a session and its outbox row are written together.

use rusqlite::{params, Connection, OptionalExtension, TransactionBehavior};
use serde::{Deserialize, Serialize};
use serde_json::Value;
use std::collections::HashSet;
use std::fmt;
use std::path::Path;
use std::sync::Mutex;

const LEGACY_IMPORT_KEY: &str = "legacy_local_storage_import";
const LEGACY_RAW_KEY: &str = "legacy_local_storage_raw";
const NOW: &str = "strftime('%Y-%m-%dT%H:%M:%fZ', 'now')";
/// The note on a session whose entry was discarded in History. A `deleted` answer of the server leaves no note.
const DISCARDED_NOTE: &str = "Discarded on this computer.";
const ENTRY_CHANGED: &str =
    "This entry was sent or changed in the meantime. Close the editor and look at it again.";

const SCHEMA_V1: &str = "
CREATE TABLE tasks (
    id TEXT PRIMARY KEY,
    project_id INTEGER NOT NULL,
    project_name TEXT,
    title TEXT NOT NULL,
    status TEXT NOT NULL CHECK (status IN ('in_progress', 'completed')),
    billable INTEGER NOT NULL DEFAULT 1,
    current_remark TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);
CREATE TABLE sessions (
    uuid TEXT PRIMARY KEY,
    task_id TEXT NOT NULL REFERENCES tasks(id),
    started_at TEXT NOT NULL,
    ended_at TEXT NOT NULL,
    duration_seconds INTEGER NOT NULL CHECK (duration_seconds >= 0),
    remark TEXT NOT NULL DEFAULT '',
    sync_status TEXT NOT NULL DEFAULT 'pending'
        CHECK (sync_status IN ('pending', 'synced', 'locked', 'deleted', 'rejected', 'legacy')),
    sync_error TEXT,
    server_id INTEGER,
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);
CREATE INDEX sessions_task_id ON sessions(task_id);
CREATE TABLE outbox (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    entry_uuid TEXT NOT NULL UNIQUE,
    kind TEXT NOT NULL CHECK (kind IN ('session', 'legacy_task', 'entry')),
    task_id TEXT,
    payload TEXT NOT NULL,
    attempts INTEGER NOT NULL DEFAULT 0,
    last_error TEXT,
    rejected INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    last_attempt_at TEXT
);
CREATE TABLE active_timer (
    id INTEGER PRIMARY KEY CHECK (id = 1),
    task_id TEXT NOT NULL REFERENCES tasks(id),
    started_at TEXT,
    remark TEXT NOT NULL DEFAULT ''
);
CREATE TABLE meta (
    key TEXT PRIMARY KEY,
    value TEXT NOT NULL
);
";

#[derive(Debug)]
pub enum StoreError {
    Db(rusqlite::Error),
    Invalid(String),
}

impl fmt::Display for StoreError {
    fn fmt(&self, f: &mut fmt::Formatter<'_>) -> fmt::Result {
        match self {
            StoreError::Db(e) => write!(f, "Local database error: {e}"),
            StoreError::Invalid(message) => f.write_str(message),
        }
    }
}

impl From<rusqlite::Error> for StoreError {
    fn from(e: rusqlite::Error) -> Self {
        StoreError::Db(e)
    }
}

pub type StoreResult<T> = Result<T, StoreError>;

/// The open database, shared by the Tauri commands. Holds the open error instead when the file cannot be used.
pub struct Store {
    conn: Result<Mutex<Connection>, String>,
}

impl Store {
    pub fn open(path: &Path) -> Self {
        let conn = open_connection(path)
            .map(Mutex::new)
            .map_err(|e| format!("Cannot open the local database {}: {e}", path.display()));
        Self { conn }
    }

    pub fn unavailable(reason: String) -> Self {
        Self { conn: Err(reason) }
    }

    pub fn with<T>(&self, f: impl FnOnce(&mut Connection) -> StoreResult<T>) -> Result<T, String> {
        let mutex = self.conn.as_ref().map_err(Clone::clone)?;
        // A panic inside a transaction rolls it back, so the connection is still consistent.
        let mut conn = mutex
            .lock()
            .unwrap_or_else(|poisoned| poisoned.into_inner());
        f(&mut conn).map_err(|e| e.to_string())
    }
}

pub fn open_connection(path: &Path) -> rusqlite::Result<Connection> {
    let conn = Connection::open(path)?;
    prepare(&conn)?;
    Ok(conn)
}

/// Sets durable write options and creates or upgrades the tables.
pub fn prepare(conn: &Connection) -> rusqlite::Result<()> {
    let _mode: String = conn.query_row("PRAGMA journal_mode = WAL", [], |row| row.get(0))?;
    conn.execute_batch(
        "PRAGMA synchronous = FULL; PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 5000;",
    )?;

    let version: i64 = conn.query_row("PRAGMA user_version", [], |row| row.get(0))?;
    if version < 1 {
        conn.execute_batch(&format!(
            "BEGIN; {SCHEMA_V1} PRAGMA user_version = 1; COMMIT;"
        ))?;
    }
    Ok(())
}

#[derive(Debug, Clone, Deserialize, Serialize, PartialEq)]
#[serde(rename_all = "camelCase")]
pub struct TaskInput {
    pub id: String,
    pub project_id: i64,
    #[serde(default)]
    pub project_name: Option<String>,
    pub title: String,
    pub status: String,
    pub billable: bool,
    #[serde(default)]
    pub current_remark: Option<String>,
    pub created_at: String,
    pub updated_at: String,
}

#[derive(Debug, Clone, Deserialize)]
pub struct SessionInput {
    pub uuid: String,
    pub task_id: String,
    pub started_at: String,
    pub ended_at: String,
    pub duration_seconds: i64,
    #[serde(default)]
    pub remark: String,
    /// Only read by the legacy import; sessions of a commit always start as `pending`.
    #[serde(default)]
    pub sync_status: Option<String>,
}

#[derive(Debug, Clone, Deserialize)]
pub struct OutboxInput {
    pub entry_uuid: String,
    pub kind: String,
    #[serde(default)]
    pub task_id: Option<String>,
    pub payload: Value,
}

#[derive(Debug, Clone, Deserialize, Serialize, PartialEq)]
#[serde(rename_all = "camelCase")]
pub struct ActiveTimer {
    pub task_id: String,
    /// Start of the current run; `None` while paused.
    pub started_at: Option<String>,
    #[serde(default)]
    pub remark: String,
}

#[derive(Debug, Clone, Deserialize)]
#[serde(rename_all = "camelCase")]
pub struct RemarkChange {
    pub task_id: String,
    pub remark: String,
}

#[derive(Debug, Clone, Default, Deserialize)]
#[serde(tag = "action", rename_all = "lowercase")]
pub enum ActiveChange {
    #[default]
    Keep,
    Clear,
    Set(ActiveTimer),
    /// Changes only the remark, so a late remark save can never move the run's start.
    Remark(RemarkChange),
}

/// The timer state a step was computed from. A step made from an outdated state is refused,
/// so the same run can never be saved twice (double click, auto-pause at the same moment).
#[derive(Debug, Clone, Deserialize, PartialEq)]
#[serde(rename_all = "camelCase")]
pub struct ExpectedTimer {
    pub task_id: Option<String>,
    pub started_at: Option<String>,
}

/// One timer step: changed tasks, finished sessions with their outbox rows, and the running timer.
#[derive(Debug, Default, Deserialize)]
pub struct Commit {
    #[serde(default)]
    pub tasks: Vec<TaskInput>,
    #[serde(default)]
    pub sessions: Vec<SessionInput>,
    #[serde(default)]
    pub outbox: Vec<OutboxInput>,
    #[serde(default)]
    pub active: ActiveChange,
    #[serde(default)]
    pub expect: Option<ExpectedTimer>,
}

#[derive(Debug, Default, Deserialize)]
pub struct LegacyImport {
    #[serde(default)]
    pub tasks: Vec<TaskInput>,
    #[serde(default)]
    pub sessions: Vec<SessionInput>,
    #[serde(default)]
    pub outbox: Vec<OutboxInput>,
    #[serde(default)]
    pub active: Option<ActiveTimer>,
    /// The original localStorage values, kept as a backup.
    #[serde(default)]
    pub raw: String,
}

/// The server's answer for one outbox row.
#[derive(Debug, Clone, Deserialize)]
pub struct ApplyOp {
    pub outbox_id: i64,
    pub status: String,
    #[serde(default)]
    pub error: Option<String>,
    #[serde(default)]
    pub server_id: Option<i64>,
    /// Legacy sessions the server copy does not cover, to send as entries of their own.
    #[serde(default)]
    pub requeue: Vec<OutboxInput>,
}

/// One part of an outbox entry corrected or split in History. A session entry gets these times on its session row.
#[derive(Debug, Clone, Deserialize)]
pub struct FixPart {
    pub uuid: String,
    pub started_at: String,
    pub ended_at: String,
    pub duration_seconds: i64,
    #[serde(default)]
    pub remark: String,
    pub payload: Value,
}

/// A corrected or split outbox entry (mostly one the server rejected). The first part keeps the entry's uuid.
#[derive(Debug, Clone, Deserialize)]
pub struct OutboxFix {
    pub outbox_id: i64,
    pub entry_uuid: String,
    pub parts: Vec<FixPart>,
}

/// An outbox entry moved to another project in History (e.g. its project was deleted on the website).
#[derive(Debug, Clone, Deserialize)]
pub struct OutboxMove {
    pub outbox_id: i64,
    pub entry_uuid: String,
    pub project_id: i64,
    /// Sent with an entry that has no session; a session entry takes the billable flag of its new task.
    pub billable: bool,
    /// For a session entry: the task of that project the session moves to.
    #[serde(default)]
    pub task_id: Option<String>,
    /// That task when it does not exist yet; it is created in the same transaction.
    #[serde(default)]
    pub new_task: Option<TaskInput>,
}

/// A rejected outbox entry thrown away in History, so it is never sent.
#[derive(Debug, Clone, Deserialize)]
pub struct OutboxDiscard {
    pub outbox_id: i64,
    pub entry_uuid: String,
}

#[derive(Debug, Clone, Serialize, PartialEq)]
pub struct SessionView {
    pub uuid: String,
    pub started_at: String,
    pub ended_at: String,
    pub duration_seconds: i64,
    pub remark: String,
    pub sync_status: String,
    pub sync_error: Option<String>,
}

#[derive(Debug, Clone, Serialize)]
#[serde(rename_all = "camelCase")]
pub struct TaskView {
    pub id: String,
    pub project_id: i64,
    pub project_name: Option<String>,
    pub title: String,
    pub status: String,
    pub billable: bool,
    pub current_remark: String,
    pub created_at: String,
    pub updated_at: String,
    /// Sum of the sessions, without the ones deleted on the server.
    pub total_seconds: i64,
    pub sessions: Vec<SessionView>,
}

#[derive(Debug, Clone, Serialize)]
pub struct OutboxView {
    pub id: i64,
    pub entry_uuid: String,
    pub kind: String,
    pub task_id: Option<String>,
    pub payload: Value,
    pub attempts: i64,
    pub last_error: Option<String>,
    pub rejected: bool,
    pub created_at: String,
    pub last_attempt_at: Option<String>,
    /// For a `legacy_task` row: the sessions it covers.
    pub sessions: Vec<SessionView>,
}

#[derive(Debug, Clone, Serialize)]
pub struct Snapshot {
    pub tasks: Vec<TaskView>,
    pub active: Option<ActiveTimer>,
    pub outbox: Vec<OutboxView>,
}

fn session_view(row: &rusqlite::Row<'_>) -> rusqlite::Result<SessionView> {
    Ok(SessionView {
        uuid: row.get(0)?,
        started_at: row.get(1)?,
        ended_at: row.get(2)?,
        duration_seconds: row.get(3)?,
        remark: row.get(4)?,
        sync_status: row.get(5)?,
        sync_error: row.get(6)?,
    })
}

const SESSION_COLUMNS: &str =
    "uuid, started_at, ended_at, duration_seconds, remark, sync_status, sync_error";

pub fn snapshot(conn: &Connection) -> StoreResult<Snapshot> {
    let mut sessions_stmt = conn.prepare(&format!(
        "SELECT {SESSION_COLUMNS} FROM sessions WHERE task_id = ?1 ORDER BY started_at DESC, created_at DESC"
    ))?;
    let mut tasks_stmt = conn.prepare(
        "SELECT id, project_id, project_name, title, status, billable, current_remark, created_at, updated_at
         FROM tasks ORDER BY created_at DESC, rowid DESC",
    )?;
    let rows = tasks_stmt
        .query_map([], |row| {
            Ok(TaskView {
                id: row.get(0)?,
                project_id: row.get(1)?,
                project_name: row.get(2)?,
                title: row.get(3)?,
                status: row.get(4)?,
                billable: row.get(5)?,
                current_remark: row.get(6)?,
                created_at: row.get(7)?,
                updated_at: row.get(8)?,
                total_seconds: 0,
                sessions: Vec::new(),
            })
        })?
        .collect::<rusqlite::Result<Vec<_>>>()?;

    let mut tasks = Vec::with_capacity(rows.len());
    for mut task in rows {
        task.sessions = sessions_stmt
            .query_map([&task.id], session_view)?
            .collect::<rusqlite::Result<Vec<_>>>()?;
        task.total_seconds = task
            .sessions
            .iter()
            .filter(|s| s.sync_status != "deleted")
            .map(|s| s.duration_seconds)
            .sum();
        tasks.push(task);
    }

    let active = conn
        .query_row(
            "SELECT task_id, started_at, remark FROM active_timer WHERE id = 1",
            [],
            |row| {
                Ok(ActiveTimer {
                    task_id: row.get(0)?,
                    started_at: row.get(1)?,
                    remark: row.get(2)?,
                })
            },
        )
        .optional()?;

    Ok(Snapshot {
        tasks,
        active,
        outbox: outbox_items(conn, None)?,
    })
}

/// Outbox rows, oldest first, rejected ones last so they cannot hold up the rest of a full batch.
pub fn outbox_items(conn: &Connection, limit: Option<i64>) -> StoreResult<Vec<OutboxView>> {
    let mut stmt = conn.prepare(
        "SELECT id, entry_uuid, kind, task_id, payload, attempts, last_error, rejected, created_at, last_attempt_at
         FROM outbox ORDER BY rejected, id LIMIT ?1",
    )?;
    let rows = stmt
        .query_map([limit.unwrap_or(-1)], |row| {
            let payload: String = row.get(4)?;
            Ok(OutboxView {
                id: row.get(0)?,
                entry_uuid: row.get(1)?,
                kind: row.get(2)?,
                task_id: row.get(3)?,
                payload: serde_json::from_str(&payload).unwrap_or(Value::Null),
                attempts: row.get(5)?,
                last_error: row.get(6)?,
                rejected: row.get(7)?,
                created_at: row.get(8)?,
                last_attempt_at: row.get(9)?,
                sessions: Vec::new(),
            })
        })?
        .collect::<rusqlite::Result<Vec<_>>>()?;

    let mut legacy_stmt = conn.prepare(&format!(
        "SELECT {SESSION_COLUMNS} FROM sessions WHERE task_id = ?1 AND sync_status = 'legacy' ORDER BY started_at"
    ))?;
    let mut items = Vec::with_capacity(rows.len());
    for mut item in rows {
        if item.kind == "legacy_task" {
            if let Some(task_id) = &item.task_id {
                item.sessions = legacy_stmt
                    .query_map([task_id], session_view)?
                    .collect::<rusqlite::Result<Vec<_>>>()?;
            }
        }
        items.push(item);
    }
    Ok(items)
}

fn upsert_task(conn: &Connection, task: &TaskInput) -> StoreResult<()> {
    conn.execute(
        "INSERT INTO tasks (id, project_id, project_name, title, status, billable, current_remark, created_at, updated_at)
         VALUES (?1, ?2, ?3, ?4, ?5, ?6, ?7, ?8, ?9)
         ON CONFLICT(id) DO UPDATE SET
            project_id = excluded.project_id, project_name = excluded.project_name, title = excluded.title,
            status = excluded.status, billable = excluded.billable, current_remark = excluded.current_remark,
            updated_at = excluded.updated_at",
        params![
            task.id,
            task.project_id,
            task.project_name,
            task.title,
            task.status,
            task.billable,
            task.current_remark.clone().unwrap_or_default(),
            task.created_at,
            task.updated_at,
        ],
    )?;
    Ok(())
}

fn insert_session(conn: &Connection, session: &SessionInput, sync_status: &str) -> StoreResult<()> {
    if session.duration_seconds < 0 {
        return Err(StoreError::Invalid(format!(
            "Session {} has a negative duration.",
            session.uuid
        )));
    }
    conn.execute(
        "INSERT INTO sessions (uuid, task_id, started_at, ended_at, duration_seconds, remark, sync_status)
         VALUES (?1, ?2, ?3, ?4, ?5, ?6, ?7)
         ON CONFLICT(uuid) DO NOTHING",
        params![
            session.uuid,
            session.task_id,
            session.started_at,
            session.ended_at,
            session.duration_seconds,
            session.remark,
            sync_status,
        ],
    )?;
    Ok(())
}

/// Adds an entry to the outbox. A newer copy of the same entry replaces the waiting one and gets a new id,
/// so an answer for the older copy can no longer clear it.
fn enqueue(conn: &Connection, item: &OutboxInput) -> StoreResult<()> {
    if !matches!(item.kind.as_str(), "session" | "legacy_task" | "entry") {
        return Err(StoreError::Invalid(format!(
            "Unknown outbox kind {}.",
            item.kind
        )));
    }
    conn.execute(
        "INSERT OR REPLACE INTO outbox (entry_uuid, kind, task_id, payload) VALUES (?1, ?2, ?3, ?4)",
        params![item.entry_uuid, item.kind, item.task_id, item.payload.to_string()],
    )?;
    Ok(())
}

fn set_active(conn: &Connection, change: &ActiveChange) -> StoreResult<()> {
    match change {
        ActiveChange::Keep => {}
        ActiveChange::Clear => {
            conn.execute("DELETE FROM active_timer", [])?;
        }
        ActiveChange::Set(active) => {
            conn.execute(
                "INSERT OR REPLACE INTO active_timer (id, task_id, started_at, remark) VALUES (1, ?1, ?2, ?3)",
                params![active.task_id, active.started_at, active.remark],
            )?;
        }
        ActiveChange::Remark(change) => {
            conn.execute(
                "UPDATE active_timer SET remark = ?2 WHERE id = 1 AND task_id = ?1",
                params![change.task_id, change.remark],
            )?;
        }
    }
    Ok(())
}

fn current_timer(conn: &Connection) -> StoreResult<ExpectedTimer> {
    let row: Option<(String, Option<String>)> = conn
        .query_row(
            "SELECT task_id, started_at FROM active_timer WHERE id = 1",
            [],
            |row| Ok((row.get(0)?, row.get(1)?)),
        )
        .optional()?;
    Ok(match row {
        Some((task_id, started_at)) => ExpectedTimer {
            task_id: Some(task_id),
            started_at,
        },
        None => ExpectedTimer {
            task_id: None,
            started_at: None,
        },
    })
}

/// Saves one timer step. Every new session must come with its outbox row, so no session is left unsent.
pub fn commit(conn: &mut Connection, change: &Commit) -> StoreResult<()> {
    for session in &change.sessions {
        let queued = change
            .outbox
            .iter()
            .any(|item| item.kind == "session" && item.entry_uuid == session.uuid);
        if !queued {
            return Err(StoreError::Invalid(format!(
                "Session {} has no outbox entry.",
                session.uuid
            )));
        }
    }

    let tx = conn.transaction_with_behavior(TransactionBehavior::Immediate)?;
    if let Some(expected) = &change.expect {
        if current_timer(&tx)? != *expected {
            return Err(StoreError::Invalid(
                "The timer changed in the meantime, so this step was not saved. Check the timer and try again.".into(),
            ));
        }
    }
    for task in &change.tasks {
        upsert_task(&tx, task)?;
    }
    for session in &change.sessions {
        insert_session(&tx, session, "pending")?;
    }
    for item in &change.outbox {
        enqueue(&tx, item)?;
    }
    set_active(&tx, &change.active)?;
    tx.commit()?;
    Ok(())
}

/// Moves the old localStorage data in, once. Returns false when it was imported before.
pub fn import_legacy(conn: &mut Connection, data: &LegacyImport) -> StoreResult<bool> {
    let tx = conn.transaction_with_behavior(TransactionBehavior::Immediate)?;
    let done: Option<String> = tx
        .query_row(
            "SELECT value FROM meta WHERE key = ?1",
            [LEGACY_IMPORT_KEY],
            |row| row.get(0),
        )
        .optional()?;
    if done.is_some() {
        return Ok(false);
    }

    for task in &data.tasks {
        tx.execute(
            "INSERT INTO tasks (id, project_id, project_name, title, status, billable, current_remark, created_at, updated_at)
             VALUES (?1, ?2, ?3, ?4, ?5, ?6, ?7, ?8, ?9) ON CONFLICT(id) DO NOTHING",
            params![
                task.id,
                task.project_id,
                task.project_name,
                task.title,
                task.status,
                task.billable,
                task.current_remark.clone().unwrap_or_default(),
                task.created_at,
                task.updated_at,
            ],
        )?;
    }
    for session in &data.sessions {
        insert_session(
            &tx,
            session,
            session.sync_status.as_deref().unwrap_or("legacy"),
        )?;
    }
    for item in &data.outbox {
        enqueue(&tx, item)?;
    }
    if let Some(active) = &data.active {
        let task_exists: bool = tx.query_row(
            "SELECT EXISTS(SELECT 1 FROM tasks WHERE id = ?1)",
            [&active.task_id],
            |row| row.get(0),
        )?;
        if task_exists {
            set_active(&tx, &ActiveChange::Set(active.clone()))?;
        }
    }
    tx.execute(
        "INSERT OR REPLACE INTO meta (key, value) VALUES (?1, ?2)",
        params![LEGACY_RAW_KEY, data.raw],
    )?;
    tx.execute(
        &format!("INSERT INTO meta (key, value) VALUES (?1, {NOW})"),
        [LEGACY_IMPORT_KEY],
    )?;
    tx.commit()?;
    Ok(true)
}

/// Records the server's per-entry answers. A row leaves the outbox only on saved, locked or deleted.
pub fn apply_results(conn: &mut Connection, ops: &[ApplyOp]) -> StoreResult<()> {
    if let Some(op) = ops.iter().find(|op| {
        !matches!(
            op.status.as_str(),
            "saved" | "locked" | "deleted" | "rejected"
        )
    }) {
        return Err(StoreError::Invalid(format!(
            "Unknown sync status {}.",
            op.status
        )));
    }

    let tx = conn.transaction_with_behavior(TransactionBehavior::Immediate)?;
    for op in ops {
        let row: Option<(String, String, Option<String>)> = tx
            .query_row(
                "SELECT entry_uuid, kind, task_id FROM outbox WHERE id = ?1",
                [op.outbox_id],
                |row| Ok((row.get(0)?, row.get(1)?, row.get(2)?)),
            )
            .optional()?;
        // Gone or replaced by a newer copy, which is still waiting to be sent.
        let Some((entry_uuid, kind, task_id)) = row else {
            continue;
        };

        if op.status == "rejected" {
            tx.execute(
                &format!(
                    "UPDATE outbox SET attempts = attempts + 1, rejected = 1, last_error = ?2, last_attempt_at = {NOW} WHERE id = ?1"
                ),
                params![op.outbox_id, op.error],
            )?;
            if kind == "session" {
                tx.execute(
                    "UPDATE sessions SET sync_status = 'rejected', sync_error = ?2 WHERE uuid = ?1",
                    params![entry_uuid, op.error],
                )?;
            }
            continue;
        }

        let local_status = if op.status == "saved" {
            "synced"
        } else {
            op.status.as_str()
        };
        tx.execute("DELETE FROM outbox WHERE id = ?1", [op.outbox_id])?;
        match kind.as_str() {
            "session" => {
                tx.execute(
                    "UPDATE sessions SET sync_status = ?2, sync_error = NULL, server_id = COALESCE(?3, server_id) WHERE uuid = ?1",
                    params![entry_uuid, local_status, op.server_id],
                )?;
            }
            "legacy_task" => {
                let task_id = task_id.unwrap_or_default();
                for item in &op.requeue {
                    let moved = tx.execute(
                        "UPDATE sessions SET sync_status = 'pending', sync_error = NULL
                         WHERE uuid = ?1 AND task_id = ?2 AND sync_status = 'legacy'",
                        params![item.entry_uuid, task_id],
                    )?;
                    if moved == 1 {
                        enqueue(&tx, item)?;
                    }
                }
                tx.execute(
                    "UPDATE sessions SET sync_status = ?2, sync_error = NULL WHERE task_id = ?1 AND sync_status = 'legacy'",
                    params![task_id, local_status],
                )?;
            }
            _ => {}
        }
    }
    tx.commit()?;
    Ok(())
}

/// The outbox row an edit in History was made from.
struct WaitingEntry {
    kind: String,
    task_id: Option<String>,
    payload: String,
    rejected: bool,
}

/// Finds that row. It is gone when it was sent in the meantime, and has a new id when it was replaced.
fn waiting_entry(conn: &Connection, outbox_id: i64, entry_uuid: &str) -> StoreResult<WaitingEntry> {
    conn.query_row(
        "SELECT kind, task_id, payload, rejected FROM outbox WHERE id = ?1 AND entry_uuid = ?2",
        params![outbox_id, entry_uuid],
        |row| {
            Ok(WaitingEntry {
                kind: row.get(0)?,
                task_id: row.get(1)?,
                payload: row.get(2)?,
                rejected: row.get(3)?,
            })
        },
    )
    .optional()?
    .ok_or_else(|| StoreError::Invalid(ENTRY_CHANGED.into()))
}

fn check_fix_parts(fix: &OutboxFix) -> StoreResult<()> {
    let Some(first) = fix.parts.first() else {
        return Err(StoreError::Invalid(
            "Keep at least one part of the entry.".into(),
        ));
    };
    if first.uuid != fix.entry_uuid {
        return Err(StoreError::Invalid(
            "The first part must keep the uuid of the entry.".into(),
        ));
    }
    let mut seen = HashSet::new();
    for part in &fix.parts {
        if !seen.insert(part.uuid.to_lowercase()) {
            return Err(StoreError::Invalid(format!(
                "Part {} is in the entry twice.",
                part.uuid
            )));
        }
        if part.duration_seconds <= 0 {
            return Err(StoreError::Invalid(format!(
                "Part {} has no time worked.",
                part.uuid
            )));
        }
        if part.payload.get("uuid").and_then(Value::as_str) != Some(part.uuid.as_str()) {
            return Err(StoreError::Invalid(format!(
                "The entry of part {} carries another uuid.",
                part.uuid
            )));
        }
    }
    Ok(())
}

/// Replaces an outbox entry with its corrected or split parts, in one transaction.
///
/// - The first part keeps the entry's uuid and kind: the outbox row is replaced (new id, no error, no attempts),
///   so an answer for the old copy can no longer clear it.
/// - A `session` entry: its session row gets the first part's times and goes back to `pending`; every other part
///   becomes a new session of the same task with its own outbox row.
/// - Other kinds: every other part becomes an `entry` row. An old per-task entry (`legacy_task`) is never split,
///   because a locked answer for it sends the task's later sessions on their own, which would count time twice.
pub fn fix_outbox(conn: &mut Connection, fix: &OutboxFix) -> StoreResult<()> {
    check_fix_parts(fix)?;

    let tx = conn.transaction_with_behavior(TransactionBehavior::Immediate)?;
    let WaitingEntry { kind, task_id, .. } = waiting_entry(&tx, fix.outbox_id, &fix.entry_uuid)?;
    if kind == "legacy_task" && fix.parts.len() > 1 {
        return Err(StoreError::Invalid(
            "An entry of the old timer cannot be split. Correct its times instead.".into(),
        ));
    }

    let (first, rest) = fix.parts.split_first().expect("checked above");
    for part in rest {
        let taken: bool = tx.query_row(
            "SELECT EXISTS(SELECT 1 FROM outbox WHERE entry_uuid = ?1) OR EXISTS(SELECT 1 FROM sessions WHERE uuid = ?1)",
            [&part.uuid],
            |row| row.get(0),
        )?;
        if taken {
            return Err(StoreError::Invalid(format!(
                "Part {} is already in use.",
                part.uuid
            )));
        }
    }

    let rest_kind = if kind == "session" {
        "session"
    } else {
        "entry"
    };
    if kind == "session" {
        let Some(task_id) = task_id.as_deref() else {
            return Err(StoreError::Invalid(
                "This entry has no task on this computer.".into(),
            ));
        };
        let updated = tx.execute(
            "UPDATE sessions SET started_at = ?2, ended_at = ?3, duration_seconds = ?4, remark = ?5,
                sync_status = 'pending', sync_error = NULL
             WHERE uuid = ?1",
            params![
                first.uuid,
                first.started_at,
                first.ended_at,
                first.duration_seconds,
                first.remark
            ],
        )?;
        if updated != 1 {
            return Err(StoreError::Invalid(
                "The work session of this entry is missing.".into(),
            ));
        }
        for part in rest {
            let session = SessionInput {
                uuid: part.uuid.clone(),
                task_id: task_id.to_string(),
                started_at: part.started_at.clone(),
                ended_at: part.ended_at.clone(),
                duration_seconds: part.duration_seconds,
                remark: part.remark.clone(),
                sync_status: None,
            };
            insert_session(&tx, &session, "pending")?;
        }
    }

    enqueue(
        &tx,
        &OutboxInput {
            entry_uuid: first.uuid.clone(),
            kind,
            task_id: task_id.clone(),
            payload: first.payload.clone(),
        },
    )?;
    for part in rest {
        enqueue(
            &tx,
            &OutboxInput {
                entry_uuid: part.uuid.clone(),
                kind: rest_kind.into(),
                task_id: task_id.clone(),
                payload: part.payload.clone(),
            },
        )?;
    }
    tx.commit()?;
    Ok(())
}

/// Moves an outbox entry to another project and queues it again (new id, no error, no attempts), in one transaction.
///
/// - A `session` entry: its session moves to a task of that project (`task_id`, created from `new_task` when new)
///   and goes back to `pending`; the entry takes that task's billable flag. The task it leaves keeps its other sessions.
/// - Other kinds change only what is sent: an old per-task entry keeps covering its old sessions (its uuid is
///   their task's id), and an `entry` has no task.
///
/// Only `project_id` and `billable` of the entry change; its uuid, times, task name and notes stay.
pub fn move_outbox(conn: &mut Connection, change: &OutboxMove) -> StoreResult<()> {
    if let Some(task) = &change.new_task {
        if change.task_id.as_deref() != Some(task.id.as_str()) {
            return Err(StoreError::Invalid(
                "The new task must be the task the entry moves to.".into(),
            ));
        }
        if task.project_id != change.project_id {
            return Err(StoreError::Invalid(
                "The new task belongs to another project.".into(),
            ));
        }
    }

    let tx = conn.transaction_with_behavior(TransactionBehavior::Immediate)?;
    let row = waiting_entry(&tx, change.outbox_id, &change.entry_uuid)?;
    let mut payload: Value = serde_json::from_str(&row.payload).unwrap_or(Value::Null);
    if !payload.is_object() {
        return Err(StoreError::Invalid(
            "This entry cannot be read, so it cannot be moved.".into(),
        ));
    }

    let (task_id, billable) = if row.kind == "session" {
        let Some(target) = change.task_id.as_deref() else {
            return Err(StoreError::Invalid(
                "Pick the task the work session moves to.".into(),
            ));
        };
        if let Some(task) = &change.new_task {
            let exists: bool = tx.query_row(
                "SELECT EXISTS(SELECT 1 FROM tasks WHERE id = ?1)",
                [&task.id],
                |r| r.get(0),
            )?;
            if exists {
                return Err(StoreError::Invalid(format!(
                    "Task {} already exists.",
                    task.id
                )));
            }
            upsert_task(&tx, task)?;
        }
        let target_task: Option<(i64, bool)> = tx
            .query_row(
                "SELECT project_id, billable FROM tasks WHERE id = ?1",
                [target],
                |r| Ok((r.get(0)?, r.get(1)?)),
            )
            .optional()?;
        let Some((project_id, billable)) = target_task else {
            return Err(StoreError::Invalid(
                "The task to move to is missing.".into(),
            ));
        };
        if project_id != change.project_id {
            return Err(StoreError::Invalid(
                "The task to move to belongs to another project.".into(),
            ));
        }
        let moved = tx.execute(
            "UPDATE sessions SET task_id = ?2, sync_status = 'pending', sync_error = NULL WHERE uuid = ?1",
            params![change.entry_uuid, target],
        )?;
        if moved != 1 {
            return Err(StoreError::Invalid(
                "The work session of this entry is missing.".into(),
            ));
        }
        (Some(target.to_string()), billable)
    } else {
        if change.task_id.is_some() || change.new_task.is_some() {
            return Err(StoreError::Invalid(
                "Only a work session moves to another task.".into(),
            ));
        }
        (row.task_id, change.billable)
    };

    if let Some(fields) = payload.as_object_mut() {
        fields.insert("project_id".into(), Value::from(change.project_id));
        fields.insert("billable".into(), Value::Bool(billable));
    }
    enqueue(
        &tx,
        &OutboxInput {
            entry_uuid: change.entry_uuid.clone(),
            kind: row.kind,
            task_id,
            payload,
        },
    )?;
    tx.commit()?;
    Ok(())
}

/// Throws away an entry the server rejected, in one transaction. Nothing is sent to the server, so a copy
/// it already holds is left as it is.
///
/// The work time stays on this computer as a record that is not counted: the session of a `session` entry, or the
/// old sessions an old per-task entry covers, become `deleted` with the note `DISCARDED_NOTE`. So a session that
/// still waits to be sent always has its outbox row; a discarded one no longer waits.
pub fn discard_outbox(conn: &mut Connection, change: &OutboxDiscard) -> StoreResult<()> {
    let tx = conn.transaction_with_behavior(TransactionBehavior::Immediate)?;
    let row = waiting_entry(&tx, change.outbox_id, &change.entry_uuid)?;
    if !row.rejected {
        return Err(StoreError::Invalid(
            "Only an entry the server refused can be discarded.".into(),
        ));
    }

    tx.execute("DELETE FROM outbox WHERE id = ?1", [change.outbox_id])?;
    match row.kind.as_str() {
        "session" => {
            tx.execute(
                "UPDATE sessions SET sync_status = 'deleted', sync_error = ?2 WHERE uuid = ?1",
                params![change.entry_uuid, DISCARDED_NOTE],
            )?;
        }
        "legacy_task" => {
            tx.execute(
                "UPDATE sessions SET sync_status = 'deleted', sync_error = ?2 WHERE task_id = ?1 AND sync_status = 'legacy'",
                params![row.task_id.unwrap_or_default(), DISCARDED_NOTE],
            )?;
        }
        _ => {}
    }
    tx.commit()?;
    Ok(())
}

/// Counts a failed attempt (server down, bad token, no answer). The rows stay for the next round.
pub fn mark_failed(conn: &mut Connection, ids: &[i64], error: &str) -> StoreResult<()> {
    let tx = conn.transaction_with_behavior(TransactionBehavior::Immediate)?;
    for id in ids {
        tx.execute(
            &format!("UPDATE outbox SET attempts = attempts + 1, last_error = ?2, last_attempt_at = {NOW} WHERE id = ?1"),
            params![id, error],
        )?;
    }
    tx.commit()?;
    Ok(())
}

#[cfg(test)]
mod tests {
    use super::*;
    use serde_json::json;

    fn db() -> Connection {
        let conn = Connection::open_in_memory().unwrap();
        prepare(&conn).unwrap();
        conn
    }

    fn task(id: &str) -> TaskInput {
        TaskInput {
            id: id.into(),
            project_id: 7,
            project_name: Some("Shop".into()),
            title: "Checkout".into(),
            status: "in_progress".into(),
            billable: true,
            current_remark: None,
            created_at: "2026-12-01T09:00:00.000Z".into(),
            updated_at: "2026-12-01T09:00:00.000Z".into(),
        }
    }

    fn session(uuid: &str, task_id: &str, started_at: &str, seconds: i64) -> SessionInput {
        SessionInput {
            uuid: uuid.into(),
            task_id: task_id.into(),
            started_at: started_at.into(),
            ended_at: started_at.into(),
            duration_seconds: seconds,
            remark: String::new(),
            sync_status: None,
        }
    }

    fn outbox(uuid: &str, kind: &str, task_id: &str) -> OutboxInput {
        OutboxInput {
            entry_uuid: uuid.into(),
            kind: kind.into(),
            task_id: Some(task_id.into()),
            payload: json!({ "uuid": uuid }),
        }
    }

    fn op(outbox_id: i64, status: &str) -> ApplyOp {
        ApplyOp {
            outbox_id,
            status: status.into(),
            error: None,
            server_id: None,
            requeue: Vec::new(),
        }
    }

    fn pause_commit(conn: &mut Connection, uuid: &str, seconds: i64) {
        let change = Commit {
            tasks: vec![task("t1")],
            sessions: vec![session(uuid, "t1", "2026-12-01T10:00:00.000Z", seconds)],
            outbox: vec![outbox(uuid, "session", "t1")],
            active: ActiveChange::Set(ActiveTimer {
                task_id: "t1".into(),
                started_at: None,
                remark: "notes".into(),
            }),
            expect: None,
        };
        commit(conn, &change).unwrap();
    }

    fn session_status(conn: &Connection, uuid: &str) -> String {
        conn.query_row(
            "SELECT sync_status FROM sessions WHERE uuid = ?1",
            [uuid],
            |r| r.get(0),
        )
        .unwrap()
    }

    /// The JSON shapes the TypeScript side sends (services/local-store.ts) and reads (types/records.ts).
    #[test]
    fn json_contract_with_the_webview() {
        let change: Commit = serde_json::from_value(json!({
            "tasks": [{
                "id": "t1", "projectId": 7, "title": "Checkout", "status": "in_progress", "billable": true,
                "currentRemark": "", "createdAt": "2026-12-01T09:00:00.000Z", "updatedAt": "2026-12-01T09:00:00.000Z"
            }],
            "sessions": [{
                "uuid": "s1", "task_id": "t1", "started_at": "2026-12-01T10:00:00.000Z",
                "ended_at": "2026-12-01T10:10:00.000Z", "duration_seconds": 600, "remark": "API"
            }],
            "outbox": [{ "entry_uuid": "s1", "kind": "session", "task_id": "t1", "payload": { "uuid": "s1" } }],
            "active": { "action": "set", "taskId": "t1", "startedAt": null, "remark": "API" }
        }))
        .unwrap();
        assert_eq!(change.expect, None);
        let expecting: Commit = serde_json::from_value(json!({
            "expect": { "taskId": "t1", "startedAt": null },
            "active": { "action": "remark", "taskId": "t1", "remark": "x" }
        }))
        .unwrap();
        assert_eq!(
            expecting.expect,
            Some(ExpectedTimer {
                task_id: Some("t1".into()),
                started_at: None
            })
        );
        assert!(matches!(expecting.active, ActiveChange::Remark(_)));
        let keep: ActiveChange = serde_json::from_value(json!({ "action": "keep" })).unwrap();
        assert!(matches!(keep, ActiveChange::Keep));
        let clear: ActiveChange = serde_json::from_value(json!({ "action": "clear" })).unwrap();
        assert!(matches!(clear, ActiveChange::Clear));
        let ops: Vec<ApplyOp> = serde_json::from_value(json!([
            { "outbox_id": 1, "status": "saved", "error": null, "server_id": 5, "requeue": [] }
        ]))
        .unwrap();
        assert_eq!(ops[0].server_id, Some(5));

        let mut conn = db();
        commit(&mut conn, &change).unwrap();
        let snap = serde_json::to_value(snapshot(&conn).unwrap()).unwrap();
        assert_eq!(snap["tasks"][0]["projectId"], 7);
        assert_eq!(snap["tasks"][0]["totalSeconds"], 600);
        assert_eq!(snap["tasks"][0]["sessions"][0]["duration_seconds"], 600);
        assert_eq!(snap["tasks"][0]["sessions"][0]["sync_status"], "pending");
        assert_eq!(snap["active"]["taskId"], "t1");
        assert_eq!(snap["active"]["startedAt"], Value::Null);
        assert_eq!(snap["outbox"][0]["entry_uuid"], "s1");
        assert_eq!(snap["outbox"][0]["payload"]["uuid"], "s1");
        assert_eq!(snap["outbox"][0]["rejected"], false);
    }

    #[test]
    fn prepare_is_repeatable() {
        let conn = db();
        prepare(&conn).unwrap();
        let version: i64 = conn
            .query_row("PRAGMA user_version", [], |r| r.get(0))
            .unwrap();
        assert_eq!(version, 1);
    }

    #[test]
    fn commit_writes_task_session_outbox_and_timer_together() {
        let mut conn = db();
        pause_commit(&mut conn, "s1", 600);

        let snap = snapshot(&conn).unwrap();
        assert_eq!(snap.tasks.len(), 1);
        assert_eq!(snap.tasks[0].total_seconds, 600);
        assert_eq!(snap.tasks[0].sessions[0].sync_status, "pending");
        assert_eq!(snap.outbox.len(), 1);
        assert_eq!(snap.outbox[0].entry_uuid, "s1");
        assert_eq!(snap.active.unwrap().started_at, None);
    }

    #[test]
    fn a_step_made_from_an_outdated_timer_is_refused() {
        let mut conn = db();
        let running = ActiveChange::Set(ActiveTimer {
            task_id: "t1".into(),
            started_at: Some("2026-12-01T10:00:00.000Z".into()),
            remark: String::new(),
        });
        commit(
            &mut conn,
            &Commit {
                tasks: vec![task("t1")],
                active: running,
                ..Commit::default()
            },
        )
        .unwrap();
        let expected = ExpectedTimer {
            task_id: Some("t1".into()),
            started_at: Some("2026-12-01T10:00:00.000Z".into()),
        };
        let pause = |uuid: &str| Commit {
            tasks: vec![task("t1")],
            sessions: vec![session(uuid, "t1", "2026-12-01T10:00:00.000Z", 600)],
            outbox: vec![outbox(uuid, "session", "t1")],
            active: ActiveChange::Set(ActiveTimer {
                task_id: "t1".into(),
                started_at: None,
                remark: String::new(),
            }),
            expect: Some(expected.clone()),
        };

        commit(&mut conn, &pause("s1")).unwrap();
        assert!(
            commit(&mut conn, &pause("s2")).is_err(),
            "the second click finds the run already closed"
        );

        let snap = snapshot(&conn).unwrap();
        assert_eq!(snap.tasks[0].total_seconds, 600, "the run is counted once");
        assert_eq!(snap.outbox.len(), 1);
    }

    #[test]
    fn a_remark_change_never_moves_the_run() {
        let mut conn = db();
        pause_commit(&mut conn, "s1", 600);
        let remark = Commit {
            active: ActiveChange::Remark(RemarkChange {
                task_id: "t1".into(),
                remark: "new note".into(),
            }),
            ..Commit::default()
        };
        commit(&mut conn, &remark).unwrap();

        let active = snapshot(&conn).unwrap().active.unwrap();
        assert_eq!(active.started_at, None, "still paused");
        assert_eq!(active.remark, "new note");
    }

    #[test]
    fn commit_refuses_a_session_without_outbox_row() {
        let mut conn = db();
        let change = Commit {
            tasks: vec![task("t1")],
            sessions: vec![session("s1", "t1", "2026-12-01T10:00:00.000Z", 60)],
            ..Commit::default()
        };
        assert!(commit(&mut conn, &change).is_err());
        assert!(
            snapshot(&conn).unwrap().tasks.is_empty(),
            "nothing is written"
        );
    }

    #[test]
    fn saved_clears_the_outbox_but_keeps_the_session() {
        let mut conn = db();
        pause_commit(&mut conn, "s1", 600);
        let id = snapshot(&conn).unwrap().outbox[0].id;

        apply_results(
            &mut conn,
            &[ApplyOp {
                server_id: Some(42),
                ..op(id, "saved")
            }],
        )
        .unwrap();

        let snap = snapshot(&conn).unwrap();
        assert!(snap.outbox.is_empty());
        assert_eq!(snap.tasks[0].sessions[0].sync_status, "synced");
        assert_eq!(snap.tasks[0].total_seconds, 600);
    }

    #[test]
    fn rejected_and_failed_items_stay_for_the_next_round() {
        let mut conn = db();
        pause_commit(&mut conn, "s1", 600);
        pause_commit(&mut conn, "s2", 300);
        let ids: Vec<i64> = snapshot(&conn)
            .unwrap()
            .outbox
            .iter()
            .map(|o| o.id)
            .collect();

        apply_results(
            &mut conn,
            &[ApplyOp {
                error: Some("project_id: The selected project id is invalid.".into()),
                ..op(ids[0], "rejected")
            }],
        )
        .unwrap();
        mark_failed(&mut conn, &[ids[1]], "Network unreachable").unwrap();

        let items = outbox_items(&conn, None).unwrap();
        assert_eq!(items.len(), 2);
        assert_eq!(items[0].entry_uuid, "s2", "rejected rows come last");
        assert_eq!(items[0].last_error.as_deref(), Some("Network unreachable"));
        assert!(!items[0].rejected);
        assert_eq!(items[1].entry_uuid, "s1");
        assert!(items[1].rejected);
        assert_eq!(items[1].attempts, 1);
        assert_eq!(session_status(&conn, "s1"), "rejected");
        assert_eq!(session_status(&conn, "s2"), "pending");
    }

    #[test]
    fn locked_and_deleted_answers_are_recorded_and_time_deleted_on_the_server_leaves_the_total() {
        let mut conn = db();
        pause_commit(&mut conn, "s1", 600);
        pause_commit(&mut conn, "s2", 300);
        let ids: Vec<i64> = snapshot(&conn)
            .unwrap()
            .outbox
            .iter()
            .map(|o| o.id)
            .collect();

        apply_results(&mut conn, &[op(ids[0], "locked"), op(ids[1], "deleted")]).unwrap();

        assert_eq!(session_status(&conn, "s1"), "locked");
        assert_eq!(session_status(&conn, "s2"), "deleted");
        let snap = snapshot(&conn).unwrap();
        assert!(snap.outbox.is_empty());
        assert_eq!(snap.tasks[0].total_seconds, 600);
        assert_eq!(snap.tasks[0].sessions.len(), 2, "the local copy is kept");
    }

    #[test]
    fn an_answer_for_a_replaced_copy_does_not_clear_the_newer_one() {
        let mut conn = db();
        pause_commit(&mut conn, "s1", 600);
        let old_id = snapshot(&conn).unwrap().outbox[0].id;
        enqueue(&conn, &outbox("s1", "session", "t1")).unwrap();

        apply_results(&mut conn, &[op(old_id, "saved")]).unwrap();

        assert_eq!(outbox_items(&conn, None).unwrap().len(), 1);
        assert_eq!(session_status(&conn, "s1"), "pending");
    }

    #[test]
    fn unknown_status_is_refused() {
        let mut conn = db();
        pause_commit(&mut conn, "s1", 600);
        let id = snapshot(&conn).unwrap().outbox[0].id;
        assert!(apply_results(&mut conn, &[op(id, "maybe")]).is_err());
        assert_eq!(outbox_items(&conn, None).unwrap().len(), 1);
    }

    fn legacy_data() -> LegacyImport {
        LegacyImport {
            tasks: vec![task("t1")],
            sessions: vec![
                session("old-1", "t1", "2026-12-01T10:00:00.000Z", 600),
                session("old-2", "t1", "2026-12-03T10:00:00.000Z", 300),
            ],
            outbox: vec![outbox("t1", "legacy_task", "t1")],
            active: Some(ActiveTimer {
                task_id: "t1".into(),
                started_at: Some("2026-12-04T10:00:00.000Z".into()),
                remark: String::new(),
            }),
            raw: "{\"project_tasks_v2\":\"[]\"}".into(),
        }
    }

    #[test]
    fn legacy_import_runs_once() {
        let mut conn = db();
        assert!(import_legacy(&mut conn, &legacy_data()).unwrap());
        assert!(!import_legacy(&mut conn, &legacy_data()).unwrap());

        let snap = snapshot(&conn).unwrap();
        assert_eq!(snap.tasks.len(), 1);
        assert_eq!(snap.tasks[0].total_seconds, 900);
        assert_eq!(snap.outbox.len(), 1);
        assert_eq!(
            snap.outbox[0].sessions.len(),
            2,
            "the legacy row lists the sessions it covers"
        );
        assert!(snap.active.unwrap().started_at.is_some());
        let raw: String = conn
            .query_row(
                "SELECT value FROM meta WHERE key = ?1",
                [LEGACY_RAW_KEY],
                |r| r.get(0),
            )
            .unwrap();
        assert!(raw.contains("project_tasks_v2"));
    }

    #[test]
    fn locked_legacy_task_sends_the_uncovered_sessions_on_their_own() {
        let mut conn = db();
        import_legacy(&mut conn, &legacy_data()).unwrap();
        let id = snapshot(&conn).unwrap().outbox[0].id;

        apply_results(
            &mut conn,
            &[ApplyOp {
                requeue: vec![outbox("old-2", "session", "t1")],
                ..op(id, "locked")
            }],
        )
        .unwrap();

        assert_eq!(session_status(&conn, "old-1"), "locked");
        assert_eq!(session_status(&conn, "old-2"), "pending");
        let items = outbox_items(&conn, None).unwrap();
        assert_eq!(items.len(), 1);
        assert_eq!(items[0].entry_uuid, "old-2");
        assert_eq!(items[0].kind, "session");
    }

    fn fix_part(uuid: &str, started_at: &str, seconds: i64, remark: &str) -> FixPart {
        FixPart {
            uuid: uuid.into(),
            started_at: started_at.into(),
            ended_at: started_at.into(),
            duration_seconds: seconds,
            remark: remark.into(),
            payload: json!({ "uuid": uuid, "started_at": started_at, "duration_seconds": seconds }),
        }
    }

    /// A paused run of 30 hours that the server refused.
    fn rejected_long_run(conn: &mut Connection) -> i64 {
        pause_commit(conn, "s1", 30 * 3600);
        let id = snapshot(conn).unwrap().outbox[0].id;
        apply_results(
            conn,
            &[ApplyOp {
                error: Some("One entry can be at most 24 hours long.".into()),
                ..op(id, "rejected")
            }],
        )
        .unwrap();
        id
    }

    fn session_times(conn: &Connection, uuid: &str) -> (String, i64, String, String) {
        conn.query_row(
            "SELECT started_at, duration_seconds, remark, sync_status FROM sessions WHERE uuid = ?1",
            [uuid],
            |r| Ok((r.get(0)?, r.get(1)?, r.get(2)?, r.get(3)?)),
        )
        .unwrap()
    }

    #[test]
    fn fix_json_contract_with_the_webview() {
        let fix: OutboxFix = serde_json::from_value(json!({
            "outbox_id": 4, "entry_uuid": "s1",
            "parts": [{
                "uuid": "s1", "started_at": "2026-12-14T18:00:00.000Z", "ended_at": "2026-12-15T00:00:00.000Z",
                "duration_seconds": 21600, "remark": "", "payload": { "uuid": "s1", "notes": null }
            }]
        }))
        .unwrap();
        assert_eq!(fix.outbox_id, 4);
        assert_eq!(fix.parts[0].duration_seconds, 21600);
        assert_eq!(fix.parts[0].payload["uuid"], "s1");
    }

    #[test]
    fn a_corrected_session_is_sent_again_with_its_new_times() {
        let mut conn = db();
        let old_id = rejected_long_run(&mut conn);

        fix_outbox(
            &mut conn,
            &OutboxFix {
                outbox_id: old_id,
                entry_uuid: "s1".into(),
                parts: vec![fix_part(
                    "s1",
                    "2026-12-01T09:00:00.000Z",
                    3 * 3600,
                    "real work",
                )],
            },
        )
        .unwrap();

        let snap = snapshot(&conn).unwrap();
        assert_eq!(
            snap.tasks[0].total_seconds,
            3 * 3600,
            "the task total follows the session"
        );
        let item = &snap.outbox[0];
        assert_eq!(snap.outbox.len(), 1);
        assert_ne!(
            item.id, old_id,
            "an answer for the old copy cannot clear it"
        );
        assert!(!item.rejected);
        assert_eq!(item.attempts, 0);
        assert_eq!(item.last_error, None);
        assert_eq!(item.kind, "session");
        assert_eq!(item.payload["duration_seconds"], 3 * 3600);
        assert_eq!(
            session_times(&conn, "s1"),
            (
                "2026-12-01T09:00:00.000Z".into(),
                3 * 3600,
                "real work".into(),
                "pending".into()
            )
        );

        apply_results(&mut conn, &[op(item.id, "saved")]).unwrap();
        assert!(outbox_items(&conn, None).unwrap().is_empty());
        assert_eq!(session_status(&conn, "s1"), "synced");
    }

    #[test]
    fn a_split_session_gets_a_session_and_an_outbox_row_per_part() {
        let mut conn = db();
        let old_id = rejected_long_run(&mut conn);

        fix_outbox(
            &mut conn,
            &OutboxFix {
                outbox_id: old_id,
                entry_uuid: "s1".into(),
                parts: vec![
                    fix_part("s1", "2026-12-01T10:00:00.000Z", 14 * 3600, ""),
                    fix_part("s1-b", "2026-12-02T00:00:00.000Z", 16 * 3600, ""),
                ],
            },
        )
        .unwrap();

        let snap = snapshot(&conn).unwrap();
        assert_eq!(snap.tasks[0].sessions.len(), 2);
        assert_eq!(snap.tasks[0].total_seconds, 30 * 3600, "no time is lost");
        assert_eq!(
            snap.outbox
                .iter()
                .map(|o| (
                    o.entry_uuid.as_str(),
                    o.kind.as_str(),
                    o.task_id.as_deref(),
                    o.rejected
                ))
                .collect::<Vec<_>>(),
            vec![
                ("s1", "session", Some("t1"), false),
                ("s1-b", "session", Some("t1"), false)
            ]
        );
        assert_eq!(session_status(&conn, "s1-b"), "pending");
    }

    #[test]
    fn a_fix_is_refused_whole_when_the_entry_changed_or_a_part_is_wrong() {
        let mut conn = db();
        let old_id = rejected_long_run(&mut conn);
        pause_commit(&mut conn, "s2", 60);
        let attempt = |parts: Vec<FixPart>, outbox_id: i64| OutboxFix {
            outbox_id,
            entry_uuid: "s1".into(),
            parts,
        };
        let good = fix_part("s1", "2026-12-01T10:00:00.000Z", 3600, "");

        let refused = [
            attempt(vec![good.clone()], old_id + 100),
            attempt(vec![], old_id),
            attempt(
                vec![fix_part("other", "2026-12-01T10:00:00.000Z", 3600, "")],
                old_id,
            ),
            attempt(
                vec![fix_part("s1", "2026-12-01T10:00:00.000Z", 0, "")],
                old_id,
            ),
            attempt(
                vec![
                    good.clone(),
                    fix_part("s2", "2026-12-02T00:00:00.000Z", 60, ""),
                ],
                old_id,
            ),
            attempt(
                vec![
                    good.clone(),
                    fix_part("S1", "2026-12-02T00:00:00.000Z", 60, ""),
                ],
                old_id,
            ),
            attempt(
                vec![FixPart {
                    payload: json!({ "uuid": "s2" }),
                    ..good.clone()
                }],
                old_id,
            ),
        ];
        for fix in &refused {
            assert!(fix_outbox(&mut conn, fix).is_err(), "{fix:?}");
        }

        let items = outbox_items(&conn, None).unwrap();
        assert_eq!(items.len(), 2);
        assert_eq!(items[1].id, old_id, "the rejected row is untouched");
        assert!(items[1].rejected);
        assert_eq!(session_times(&conn, "s1").1, 30 * 3600);
        assert_eq!(session_status(&conn, "s1"), "rejected");
    }

    #[test]
    fn an_old_per_task_entry_can_be_corrected_but_not_split() {
        let mut conn = db();
        import_legacy(&mut conn, &legacy_data()).unwrap();
        let id = snapshot(&conn).unwrap().outbox[0].id;
        let part = |uuid: &str| fix_part(uuid, "2026-12-01T10:00:00.000Z", 900, "");

        let split = OutboxFix {
            outbox_id: id,
            entry_uuid: "t1".into(),
            parts: vec![part("t1"), part("t1-b")],
        };
        assert!(fix_outbox(&mut conn, &split).is_err());

        let corrected = OutboxFix {
            outbox_id: id,
            entry_uuid: "t1".into(),
            parts: vec![part("t1")],
        };
        fix_outbox(&mut conn, &corrected).unwrap();
        let items = outbox_items(&conn, None).unwrap();
        assert_eq!(items.len(), 1);
        assert_eq!(items[0].kind, "legacy_task");
        assert_eq!(
            items[0].sessions.len(),
            2,
            "it still covers the old sessions"
        );
        assert_eq!(session_status(&conn, "old-1"), "legacy");
    }

    #[test]
    fn a_split_old_entry_without_task_adds_entries_only() {
        let mut conn = db();
        let mut old_entry = outbox("e1", "entry", "x");
        old_entry.task_id = None;
        enqueue(&conn, &old_entry).unwrap();
        let id = outbox_items(&conn, None).unwrap()[0].id;

        fix_outbox(
            &mut conn,
            &OutboxFix {
                outbox_id: id,
                entry_uuid: "e1".into(),
                parts: vec![
                    fix_part("e1", "2026-12-01T10:00:00.000Z", 3600, ""),
                    fix_part("e1-b", "2026-12-02T00:00:00.000Z", 3600, ""),
                ],
            },
        )
        .unwrap();

        let items = outbox_items(&conn, None).unwrap();
        assert_eq!(
            items
                .iter()
                .map(|o| (o.entry_uuid.as_str(), o.kind.as_str(), o.task_id.clone()))
                .collect::<Vec<_>>(),
            vec![("e1", "entry", None), ("e1-b", "entry", None)]
        );
        let sessions: i64 = conn
            .query_row("SELECT COUNT(*) FROM sessions", [], |r| r.get(0))
            .unwrap();
        assert_eq!(sessions, 0);
    }

    #[test]
    fn requeue_ignores_sessions_of_other_tasks() {
        let mut conn = db();
        import_legacy(&mut conn, &legacy_data()).unwrap();
        pause_commit(&mut conn, "s9", 60);
        let legacy_id = snapshot(&conn)
            .unwrap()
            .outbox
            .iter()
            .find(|o| o.kind == "legacy_task")
            .unwrap()
            .id;

        apply_results(
            &mut conn,
            &[ApplyOp {
                requeue: vec![outbox("unknown", "session", "t1")],
                ..op(legacy_id, "saved")
            }],
        )
        .unwrap();

        assert_eq!(session_status(&conn, "old-1"), "synced");
        let items = outbox_items(&conn, None).unwrap();
        assert_eq!(items.len(), 1, "only the waiting s9 row is left");
        assert_eq!(items[0].entry_uuid, "s9");
    }

    const PROJECT_GONE: &str = "The selected project id is invalid.";

    /// Rejects the waiting row of an entry as the server does when its project was deleted. Returns the row id.
    fn reject(conn: &mut Connection, uuid: &str) -> i64 {
        let id = outbox_items(conn, None)
            .unwrap()
            .iter()
            .find(|o| o.entry_uuid == uuid)
            .unwrap()
            .id;
        apply_results(
            conn,
            &[ApplyOp {
                error: Some(PROJECT_GONE.into()),
                ..op(id, "rejected")
            }],
        )
        .unwrap();
        id
    }

    fn task_in(id: &str, project_id: i64, billable: bool) -> TaskInput {
        TaskInput {
            project_id,
            project_name: Some(format!("Project {project_id}")),
            billable,
            ..task(id)
        }
    }

    fn move_to(
        outbox_id: i64,
        uuid: &str,
        task_id: &str,
        new_task: Option<TaskInput>,
    ) -> OutboxMove {
        OutboxMove {
            outbox_id,
            entry_uuid: uuid.into(),
            project_id: 9,
            billable: true,
            task_id: Some(task_id.into()),
            new_task,
        }
    }

    fn session_task(conn: &Connection, uuid: &str) -> String {
        conn.query_row(
            "SELECT task_id FROM sessions WHERE uuid = ?1",
            [uuid],
            |r| r.get(0),
        )
        .unwrap()
    }

    fn task_total(snap: &Snapshot, id: &str) -> i64 {
        snap.tasks
            .iter()
            .find(|t| t.id == id)
            .unwrap()
            .total_seconds
    }

    #[test]
    fn move_and_discard_json_contract_with_the_webview() {
        let change: OutboxMove = serde_json::from_value(json!({
            "outbox_id": 4, "entry_uuid": "s1", "project_id": 9, "billable": false, "task_id": "t2",
            "new_task": {
                "id": "t2", "projectId": 9, "projectName": "Shop 2", "title": "Checkout", "status": "completed",
                "billable": false, "currentRemark": "", "createdAt": "2026-12-18T09:00:00.000Z",
                "updatedAt": "2026-12-18T09:00:00.000Z"
            }
        }))
        .unwrap();
        assert_eq!(change.new_task.unwrap().project_id, 9);
        let payload_only: OutboxMove = serde_json::from_value(json!({
            "outbox_id": 4, "entry_uuid": "e1", "project_id": 9, "billable": true, "task_id": null, "new_task": null
        }))
        .unwrap();
        assert_eq!((payload_only.task_id, payload_only.new_task), (None, None));
        let discard: OutboxDiscard =
            serde_json::from_value(json!({ "outbox_id": 4, "entry_uuid": "s1" })).unwrap();
        assert_eq!(discard.outbox_id, 4);
    }

    #[test]
    fn a_session_moved_to_a_new_task_is_sent_again_under_the_new_project() {
        let mut conn = db();
        pause_commit(&mut conn, "s1", 600);
        pause_commit(&mut conn, "s2", 300);
        let old_id = reject(&mut conn, "s1");

        move_outbox(
            &mut conn,
            &move_to(old_id, "s1", "t2", Some(task_in("t2", 9, false))),
        )
        .unwrap();

        let snap = snapshot(&conn).unwrap();
        assert_eq!(
            task_total(&snap, "t1"),
            300,
            "the old task keeps its other session"
        );
        assert_eq!(task_total(&snap, "t2"), 600);
        assert_eq!(session_task(&conn, "s1"), "t2");
        assert_eq!(session_status(&conn, "s1"), "pending");
        let item = snap.outbox.iter().find(|o| o.entry_uuid == "s1").unwrap();
        assert_ne!(
            item.id, old_id,
            "an answer for the old copy cannot clear it"
        );
        assert!(!item.rejected);
        assert_eq!((item.attempts, item.last_error.as_deref()), (0, None));
        assert_eq!(item.task_id.as_deref(), Some("t2"));
        assert_eq!(
            item.payload,
            json!({ "uuid": "s1", "project_id": 9, "billable": false }),
            "only the project and the billable flag of the new task change"
        );

        apply_results(&mut conn, &[op(item.id, "saved")]).unwrap();
        assert_eq!(session_status(&conn, "s1"), "synced");
    }

    #[test]
    fn a_session_moved_to_an_existing_task_of_that_project_joins_it() {
        let mut conn = db();
        pause_commit(&mut conn, "s1", 600);
        commit(
            &mut conn,
            &Commit {
                tasks: vec![task_in("t2", 9, true)],
                ..Commit::default()
            },
        )
        .unwrap();
        let old_id = reject(&mut conn, "s1");

        move_outbox(
            &mut conn,
            &OutboxMove {
                billable: false,
                ..move_to(old_id, "s1", "t2", None)
            },
        )
        .unwrap();

        let snap = snapshot(&conn).unwrap();
        assert_eq!(snap.tasks.len(), 2, "no task is added");
        assert_eq!(task_total(&snap, "t2"), 600);
        assert_eq!(
            snap.outbox[0].payload["billable"], true,
            "the task's flag wins for a session"
        );
    }

    #[test]
    fn a_move_is_refused_whole_when_the_entry_changed_or_the_task_does_not_fit() {
        let mut conn = db();
        pause_commit(&mut conn, "s1", 600);
        pause_commit(&mut conn, "s2", 300);
        let old_id = reject(&mut conn, "s1");
        let s2_id = reject(&mut conn, "s2");
        // s2's session is gone, so its move fails after the new task was written: that write is rolled back too.
        conn.execute("DELETE FROM sessions WHERE uuid = 's2'", [])
            .unwrap();
        let new_t2 = || Some(task_in("t2", 9, true));

        let refused = [
            move_to(old_id + 100, "s1", "t2", new_t2()),
            move_to(old_id, "s2", "t2", new_t2()),
            move_to(old_id, "s1", "t1", None),
            move_to(old_id, "s1", "missing", None),
            move_to(old_id, "s1", "t3", new_t2()),
            move_to(old_id, "s1", "t1", Some(task_in("t1", 9, true))),
            OutboxMove {
                task_id: None,
                new_task: None,
                ..move_to(old_id, "s1", "t2", None)
            },
            OutboxMove {
                project_id: 8,
                ..move_to(old_id, "s1", "t2", new_t2())
            },
            move_to(s2_id, "s2", "t2", new_t2()),
        ];
        for change in &refused {
            assert!(move_outbox(&mut conn, change).is_err(), "{change:?}");
        }

        let snap = snapshot(&conn).unwrap();
        assert_eq!(snap.tasks.len(), 1, "no task is left behind");
        assert_eq!(snap.outbox.len(), 2);
        let item = snap.outbox.iter().find(|o| o.entry_uuid == "s1").unwrap();
        assert_eq!(item.id, old_id, "the rejected row is untouched");
        assert!(item.rejected);
        assert_eq!(item.payload, json!({ "uuid": "s1" }));
        assert_eq!(session_task(&conn, "s1"), "t1");
        assert_eq!(session_status(&conn, "s1"), "rejected");
    }

    #[test]
    fn an_old_per_task_entry_moves_without_its_sessions() {
        let mut conn = db();
        import_legacy(&mut conn, &legacy_data()).unwrap();
        let id = reject(&mut conn, "t1");
        assert!(
            move_outbox(
                &mut conn,
                &move_to(id, "t1", "t2", Some(task_in("t2", 9, true)))
            )
            .is_err(),
            "only a work session moves to another task"
        );

        move_outbox(
            &mut conn,
            &OutboxMove {
                billable: false,
                task_id: None,
                new_task: None,
                ..move_to(id, "t1", "t2", None)
            },
        )
        .unwrap();

        let items = outbox_items(&conn, None).unwrap();
        assert_eq!(items.len(), 1);
        assert_eq!(
            (
                items[0].kind.as_str(),
                items[0].task_id.as_deref(),
                items[0].rejected
            ),
            ("legacy_task", Some("t1"), false)
        );
        assert_eq!(items[0].payload["project_id"], 9);
        assert_eq!(items[0].payload["billable"], false);
        assert_eq!(
            items[0].sessions.len(),
            2,
            "it still covers the old sessions"
        );
        assert_eq!(session_status(&conn, "old-1"), "legacy");
    }

    #[test]
    fn a_discarded_session_is_never_sent_and_no_longer_counted() {
        let mut conn = db();
        pause_commit(&mut conn, "s1", 600);
        pause_commit(&mut conn, "s2", 300);
        let id = reject(&mut conn, "s1");

        discard_outbox(
            &mut conn,
            &OutboxDiscard {
                outbox_id: id,
                entry_uuid: "s1".into(),
            },
        )
        .unwrap();

        let snap = snapshot(&conn).unwrap();
        assert_eq!(
            snap.outbox
                .iter()
                .map(|o| o.entry_uuid.as_str())
                .collect::<Vec<_>>(),
            vec!["s2"]
        );
        assert_eq!(snap.tasks[0].total_seconds, 300);
        assert_eq!(snap.tasks[0].sessions.len(), 2, "the local record is kept");
        let discarded = snap.tasks[0]
            .sessions
            .iter()
            .find(|s| s.uuid == "s1")
            .unwrap();
        assert_eq!(discarded.sync_status, "deleted");
        assert_eq!(discarded.sync_error.as_deref(), Some(DISCARDED_NOTE));
    }

    #[test]
    fn only_a_rejected_entry_as_it_is_now_can_be_discarded() {
        let mut conn = db();
        pause_commit(&mut conn, "s1", 600);
        pause_commit(&mut conn, "s2", 300);
        let rejected_id = reject(&mut conn, "s1");
        let waiting_id = outbox_items(&conn, None).unwrap()[0].id;
        let discard = |outbox_id: i64, uuid: &str| OutboxDiscard {
            outbox_id,
            entry_uuid: uuid.into(),
        };

        assert!(
            discard_outbox(&mut conn, &discard(waiting_id, "s2")).is_err(),
            "still to be sent"
        );
        assert!(
            discard_outbox(&mut conn, &discard(rejected_id + 100, "s1")).is_err(),
            "replaced"
        );
        assert!(
            discard_outbox(&mut conn, &discard(rejected_id, "s2")).is_err(),
            "another entry"
        );

        assert_eq!(outbox_items(&conn, None).unwrap().len(), 2);
        assert_eq!(session_status(&conn, "s1"), "rejected");
        assert_eq!(session_status(&conn, "s2"), "pending");
    }

    #[test]
    fn a_discarded_old_per_task_entry_takes_its_old_sessions_out_of_the_total() {
        let mut conn = db();
        import_legacy(&mut conn, &legacy_data()).unwrap();
        let id = reject(&mut conn, "t1");

        discard_outbox(
            &mut conn,
            &OutboxDiscard {
                outbox_id: id,
                entry_uuid: "t1".into(),
            },
        )
        .unwrap();

        let snap = snapshot(&conn).unwrap();
        assert!(snap.outbox.is_empty());
        assert_eq!(snap.tasks[0].total_seconds, 0);
        assert_eq!(session_status(&conn, "old-1"), "deleted");
        assert_eq!(session_status(&conn, "old-2"), "deleted");
    }
}
