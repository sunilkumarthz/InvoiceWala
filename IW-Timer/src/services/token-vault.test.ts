import test from "node:test";
import assert from "node:assert/strict";
import { moveTokenToVault, type TokenSlot } from "./token-vault.ts";

type Slot = TokenSlot & { value: string | null; writes: number };

function slot(value: string | null, fail: { get?: boolean; set?: boolean; clear?: boolean; keep?: boolean } = {}): Slot {
  const s: Slot = {
    value,
    writes: 0,
    async get() {
      if (fail.get) throw new Error("no store");
      return s.value;
    },
    async set(token: string) {
      if (fail.set) throw new Error("write failed");
      s.writes++;
      if (!fail.keep) s.value = token;
    },
    async clear() {
      if (fail.clear) throw new Error("clear failed");
      s.writes++;
      s.value = null;
    },
  };
  return s;
}

test("a token in the old file moves into an empty vault and leaves the file", async () => {
  const vault = slot(null);
  const file = slot("1|abc");
  assert.equal(await moveTokenToVault(vault, file), true);
  assert.equal(vault.value, "1|abc");
  assert.equal(file.value, null);
});

test("without a vault (browser preview, other systems) the file is left alone", async () => {
  const vault = slot(null, { get: true });
  const file = slot("1|abc");
  assert.equal(await moveTokenToVault(vault, file), false);
  assert.equal(file.value, "1|abc");
  assert.equal(file.writes, 0);
});

test("a vault write that fails or does not stick keeps the file copy", async () => {
  for (const vault of [slot(null, { set: true }), slot(null, { keep: true })]) {
    const file = slot("1|abc");
    assert.equal(await moveTokenToVault(vault, file), false);
    assert.equal(file.value, "1|abc");
  }
});

test("a vault token wins over a leftover file copy, which is removed", async () => {
  const vault = slot("2|new");
  const file = slot("1|old");
  assert.equal(await moveTokenToVault(vault, file), true);
  assert.equal(vault.value, "2|new");
  assert.equal(vault.writes, 0);
  assert.equal(file.value, null);
});

test("nothing saved anywhere: no writes, the vault is used", async () => {
  const vault = slot(null);
  const file = slot(null);
  assert.equal(await moveTokenToVault(vault, file), true);
  assert.equal(vault.writes + file.writes, 0);
});

test("a file that cannot be cleared still counts as moved", async () => {
  const vault = slot(null);
  const file = slot("1|abc", { clear: true });
  assert.equal(await moveTokenToVault(vault, file), true);
  assert.equal(vault.value, "1|abc");
});
