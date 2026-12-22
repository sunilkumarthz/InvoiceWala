import React, { useState } from "react";
import { Trash2 } from "lucide-react";
import { buildOutboxDiscard } from "../../services/entry-fix.ts";
import type { OutboxDiscard, OutboxItem } from "../../types/records";
import { cancelButtonClass, EntryDialog, RejectedEntrySummary } from "./EntryDialog";

interface DiscardEntryModalProps {
  item: OutboxItem;
  onClose: () => void;
  /** Throws the entry away; rejects with the reason when it was not saved. */
  onDiscard: (change: OutboxDiscard) => Promise<void>;
}

/** What discarding does on this computer, per kind of entry. */
function localEffect(item: OutboxItem): string {
  switch (item.kind) {
    case "session":
      return "The work session stays in its task's log, marked Discarded, and no longer counts in the task's total.";
    case "legacy_task": {
      const count = item.sessions.length;
      return `The ${count} old session${count === 1 ? "" : "s"} it covers stay in the task's log, marked Discarded, and no longer count in its total.`;
    }
    default:
      return "It is taken off the list of entries waiting to be sent.";
  }
}

/** Throws away a rejected entry, so it is never sent (e.g. its project was deleted on the website). */
export const DiscardEntryModal: React.FC<DiscardEntryModalProps> = ({ item, onClose, onDiscard }) => {
  const [saving, setSaving] = useState(false);
  const [saveError, setSaveError] = useState<string | null>(null);

  const handleDiscard = async () => {
    if (saving) return;
    setSaving(true);
    setSaveError(null);
    try {
      await onDiscard(buildOutboxDiscard(item));
    } catch (err) {
      setSaveError(err instanceof Error ? err.message : String(err));
      setSaving(false);
    }
  };

  return (
    <EntryDialog
      icon={<Trash2 className="w-4 h-4" />}
      title="Discard Rejected Entry"
      subtitle="This time is not sent to the server"
      onClose={onClose}
      footer={
        <>
          <button type="button" onClick={onClose} className={cancelButtonClass}>
            Cancel
          </button>
          <button
            type="button"
            onClick={handleDiscard}
            disabled={saving}
            className="py-2 px-3.5 bg-rose-500 hover:bg-rose-400 disabled:opacity-40 disabled:cursor-not-allowed text-white font-bold rounded-xl text-xs transition-colors shadow-sm"
          >
            {saving ? "Discarding…" : "Discard Entry"}
          </button>
        </>
      }
    >
      <RejectedEntrySummary item={item} />

      <ul className="text-xs text-slate-300 space-y-1.5 list-disc pl-4">
        <li>Nothing is sent to the server, now or later. What the server already holds stays as it is.</li>
        <li>{localEffect(item)}</li>
        <li className="text-slate-400">This cannot be undone. To keep the time under another project, use Move instead.</li>
      </ul>

      {saveError && <p className="text-[11px] text-rose-400">Not discarded: {saveError}</p>}
    </EntryDialog>
  );
};
