mod store;
mod token;

use store::{
    ApplyOp, Commit, LegacyImport, OutboxDiscard, OutboxFix, OutboxMove, OutboxView, Snapshot,
    Store,
};
use tauri::menu::{Menu, MenuItem};
use tauri::tray::{MouseButton, MouseButtonState, TrayIconBuilder, TrayIconEvent};
use tauri::{AppHandle, Emitter, Manager, State, Window, WindowEvent};

/// Event sent to the page when the close button hides the window to the tray.
const HIDDEN_TO_TRAY_EVENT: &str = "app://hidden-to-tray";

/// Brings the main window back from the tray, the taskbar or behind other windows.
fn show_main_window(app: &AppHandle) {
    if let Some(window) = app.get_webview_window("main") {
        let _ = window.unminimize();
        let _ = window.show();
        let _ = window.set_focus();
    }
}

/// Tray icon in "Show hidden icons": a left click opens the window, the menu opens or quits.
/// Quitting is safe while a timer runs: its start time is already in SQLite.
fn build_tray(app: &tauri::App) -> tauri::Result<()> {
    let open = MenuItem::with_id(app, "open", "Open InvoiceWala", true, None::<&str>)?;
    let quit = MenuItem::with_id(app, "quit", "Quit InvoiceWala", true, None::<&str>)?;
    let menu = Menu::with_items(app, &[&open, &quit])?;

    let mut tray = TrayIconBuilder::with_id("main")
        .tooltip("InvoiceWala")
        .menu(&menu)
        .show_menu_on_left_click(false)
        .on_menu_event(|app, event| match event.id().as_ref() {
            "open" => show_main_window(app),
            "quit" => app.exit(0),
            _ => {}
        })
        .on_tray_icon_event(|tray, event| {
            if let TrayIconEvent::Click {
                button: MouseButton::Left,
                button_state: MouseButtonState::Up,
                ..
            } = event
            {
                show_main_window(tray.app_handle());
            }
        });
    if let Some(icon) = app.default_window_icon() {
        tray = tray.icon(icon.clone());
    }
    tray.build(app)?;

    Ok(())
}

#[tauri::command]
fn set_always_on_top(window: Window, enabled: bool) -> Result<bool, String> {
    window
        .set_always_on_top(enabled)
        .map_err(|e| e.to_string())?;
    Ok(enabled)
}

#[cfg(windows)]
#[repr(C)]
struct LASTINPUTINFO {
    cb_size: u32,
    dw_time: u32,
}

#[cfg(windows)]
#[link(name = "user32")]
extern "system" {
    fn GetLastInputInfo(plii: *mut LASTINPUTINFO) -> i32;
    fn MessageBeep(u_type: u32) -> i32;
}

#[cfg(windows)]
#[link(name = "kernel32")]
extern "system" {
    fn GetTickCount() -> u32;
}

/// Returns the number of seconds since the last system-wide keyboard or mouse input on Windows.
#[tauri::command]
fn get_system_idle_seconds() -> Result<u64, String> {
    #[cfg(windows)]
    {
        let mut lii = LASTINPUTINFO {
            cb_size: std::mem::size_of::<LASTINPUTINFO>() as u32,
            dw_time: 0,
        };
        let res = unsafe { GetLastInputInfo(&mut lii) };
        if res == 0 {
            return Err("Failed to query last input info from user32".to_string());
        }
        let tick = unsafe { GetTickCount() };
        let elapsed_ms = tick.wrapping_sub(lii.dw_time);
        Ok((elapsed_ms / 1000) as u64)
    }
    #[cfg(not(windows))]
    {
        Ok(0)
    }
}

/// Plays a system notification chime on Windows
#[tauri::command]
fn send_system_notification(_title: String, _body: String) -> Result<(), String> {
    #[cfg(windows)]
    {
        unsafe {
            // MB_ICONASTERISK (0x00000040)
            MessageBeep(0x00000040);
        }
    }
    Ok(())
}

/// Tasks, sessions, the running timer and the outbox, as stored on this computer.
#[tauri::command]
fn store_snapshot(store: State<'_, Store>) -> Result<Snapshot, String> {
    store.with(|conn| store::snapshot(conn))
}

/// Saves one timer step in one transaction and returns the new state.
#[tauri::command]
fn store_commit(store: State<'_, Store>, change: Commit) -> Result<Snapshot, String> {
    store.with(|conn| {
        store::commit(conn, &change)?;
        store::snapshot(conn)
    })
}

/// Moves the old localStorage data in. Returns false when that was done before.
#[tauri::command]
fn store_import_legacy(store: State<'_, Store>, data: LegacyImport) -> Result<bool, String> {
    store.with(|conn| store::import_legacy(conn, &data))
}

#[tauri::command]
fn outbox_take(store: State<'_, Store>, limit: i64) -> Result<Vec<OutboxView>, String> {
    store.with(|conn| store::outbox_items(conn, Some(limit)))
}

#[tauri::command]
fn outbox_apply(store: State<'_, Store>, ops: Vec<ApplyOp>) -> Result<(), String> {
    store.with(|conn| store::apply_results(conn, &ops))
}

#[tauri::command]
fn outbox_mark_failed(store: State<'_, Store>, ids: Vec<i64>, error: String) -> Result<(), String> {
    store.with(|conn| store::mark_failed(conn, &ids, &error))
}

/// Saves an outbox entry corrected or split in History, in one transaction, and returns the new state.
#[tauri::command]
fn outbox_fix(store: State<'_, Store>, fix: OutboxFix) -> Result<Snapshot, String> {
    store.with(|conn| {
        store::fix_outbox(conn, &fix)?;
        store::snapshot(conn)
    })
}

/// Moves an outbox entry to another project, in one transaction, and returns the new state.
#[tauri::command]
fn outbox_move(store: State<'_, Store>, change: OutboxMove) -> Result<Snapshot, String> {
    store.with(|conn| {
        store::move_outbox(conn, &change)?;
        store::snapshot(conn)
    })
}

/// Throws away a rejected outbox entry (never sent), in one transaction, and returns the new state.
#[tauri::command]
fn outbox_discard(store: State<'_, Store>, change: OutboxDiscard) -> Result<Snapshot, String> {
    store.with(|conn| {
        store::discard_outbox(conn, &change)?;
        store::snapshot(conn)
    })
}

fn open_store(app: &tauri::App) -> Store {
    let dir = match app.path().app_data_dir() {
        Ok(dir) => dir,
        Err(e) => return Store::unavailable(format!("No app data folder: {e}")),
    };
    if let Err(e) = std::fs::create_dir_all(&dir) {
        return Store::unavailable(format!("Cannot create {}: {e}", dir.display()));
    }
    Store::open(&dir.join("timekeeper.sqlite3"))
}

#[cfg_attr(mobile, tauri::mobile_entry_point)]
pub fn run() {
    std::panic::set_hook(Box::new(|info| {
        let _ = std::fs::write("crash.log", format!("PANIC: {:?}", info));
    }));

    if let Err(e) = tauri::Builder::default()
        // First: a second launch only brings the running app to the front, so two timers
        // never sync the same database.
        .plugin(tauri_plugin_single_instance::init(|app, _args, _cwd| {
            show_main_window(app);
        }))
        .plugin(tauri_plugin_store::Builder::default().build())
        .plugin(tauri_plugin_shell::init())
        .setup(|app| {
            let store = open_store(app);
            app.manage(store);
            build_tray(app)?;
            Ok(())
        })
        // The close button hides the window; the timer, sync and idle check keep running.
        .on_window_event(|window, event| {
            if let WindowEvent::CloseRequested { api, .. } = event {
                if window.label() == "main" {
                    api.prevent_close();
                    let _ = window.hide();
                    let _ = window.emit(HIDDEN_TO_TRAY_EVENT, ());
                }
            }
        })
        .invoke_handler(tauri::generate_handler![
            set_always_on_top,
            get_system_idle_seconds,
            send_system_notification,
            store_snapshot,
            store_commit,
            store_import_legacy,
            outbox_take,
            outbox_apply,
            outbox_mark_failed,
            outbox_fix,
            outbox_move,
            outbox_discard,
            token::token_get,
            token::token_set,
            token::token_clear
        ])
        .run(tauri::generate_context!())
    {
        let _ = std::fs::write("error.log", format!("RUN ERROR: {:?}", e));
    }
}
