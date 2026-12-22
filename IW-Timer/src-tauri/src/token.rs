//! The desktop API token, kept in the Windows Credential Manager instead of a plain file.
//!
//! One generic credential per app identifier, target name `api_token.<identifier>`, so a test
//! copy built with another identifier never sees the real token. Other systems have no store
//! here: the commands return an error and the page keeps using its token file.

use tauri::AppHandle;

/// Credential user name; the app identifier is the service.
#[cfg(windows)]
const TOKEN_USER: &str = "api_token";

#[cfg(windows)]
mod vault {
    use super::TOKEN_USER;
    use keyring_core::{CredentialStore, Entry, Error};
    use std::collections::HashMap;
    use std::sync::{Arc, LazyLock};

    static STORE: LazyLock<Result<Arc<CredentialStore>, String>> = LazyLock::new(|| {
        windows_native_keyring_store::Store::new()
            .map(|store| store as Arc<CredentialStore>)
            .map_err(|e| format!("Windows Credential Manager is not available: {e}"))
    });

    /// Local persistence: the token belongs to this computer and never roams with the profile.
    fn entry(service: &str) -> Result<Entry, String> {
        let store = STORE.as_ref().map_err(Clone::clone)?;
        let modifiers = HashMap::from([("persistence", "Local")]);
        Entry::new_in_store_with_modifiers(store, service, TOKEN_USER, &modifiers)
            .map_err(|e| e.to_string())
    }

    pub fn get(service: &str) -> Result<Option<String>, String> {
        match entry(service)?.get_password() {
            Ok(token) => Ok(Some(token)),
            Err(Error::NoEntry) => Ok(None),
            Err(e) => Err(e.to_string()),
        }
    }

    pub fn set(service: &str, token: &str) -> Result<(), String> {
        entry(service)?
            .set_password(token)
            .map_err(|e| e.to_string())
    }

    pub fn clear(service: &str) -> Result<(), String> {
        match entry(service)?.delete_credential() {
            Ok(()) | Err(Error::NoEntry) => Ok(()),
            Err(e) => Err(e.to_string()),
        }
    }
}

#[cfg(not(windows))]
mod vault {
    const UNSUPPORTED: &str = "No secure credential store on this system";

    pub fn get(_service: &str) -> Result<Option<String>, String> {
        Err(UNSUPPORTED.into())
    }

    pub fn set(_service: &str, _token: &str) -> Result<(), String> {
        Err(UNSUPPORTED.into())
    }

    pub fn clear(_service: &str) -> Result<(), String> {
        Err(UNSUPPORTED.into())
    }
}

/// The saved token, or None when there is none yet.
#[tauri::command]
pub fn token_get(app: AppHandle) -> Result<Option<String>, String> {
    vault::get(&app.config().identifier)
}

/// Saves the token; an empty one removes it.
#[tauri::command]
pub fn token_set(app: AppHandle, token: String) -> Result<(), String> {
    let service = &app.config().identifier;
    if token.is_empty() {
        vault::clear(service)
    } else {
        vault::set(service, &token)
    }
}

/// Removes the saved token (no error when there is none).
#[tauri::command]
pub fn token_clear(app: AppHandle) -> Result<(), String> {
    vault::clear(&app.config().identifier)
}
