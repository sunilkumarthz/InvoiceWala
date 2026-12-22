/** Where a token can be kept: the Windows Credential Manager (vault) or the old plain token file. */
export interface TokenSlot {
  get(): Promise<string | null | undefined>;
  set(token: string): Promise<void>;
  clear(): Promise<void>;
}

/**
 * Runs once per app start. Moves a token still in the old plain file into the vault, and removes the
 * file copy only after the vault gives the same token back, so a failed move never loses it.
 * When the vault already has a token, a leftover file copy is removed.
 *
 * Returns true when the vault can be used, false when the app has to keep the token in the file
 * (browser preview, a system without a vault, or a move that did not stick).
 */
export async function moveTokenToVault(vault: TokenSlot, file: TokenSlot): Promise<boolean> {
  let inVault: string | null | undefined;
  try {
    inVault = await vault.get();
  } catch {
    return false;
  }

  let inFile: string | null | undefined;
  try {
    inFile = await file.get();
  } catch {
    inFile = null;
  }
  if (!inFile) return true;

  if (!inVault) {
    try {
      await vault.set(inFile);
      if ((await vault.get()) !== inFile) return false;
    } catch {
      return false;
    }
  }

  try {
    await file.clear();
  } catch {
    // The vault copy is what the app reads from now on; the file is tried again next start.
  }
  return true;
}
