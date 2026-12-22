import React, { useState } from "react";
import { FolderInput, Info } from "lucide-react";
import { useProjects } from "../../hooks/useProjects";
import { buildOutboxMove, moveProblem } from "../../services/entry-fix.ts";
import type { OutboxItem, OutboxMove, TaskItem } from "../../types/records";
import { ProjectSelectCombobox } from "../ui/ProjectSelectCombobox";
import { cancelButtonClass, EntryDialog, RejectedEntrySummary } from "./EntryDialog";

interface MoveEntryModalProps {
  item: OutboxItem;
  /** The tasks on this computer: a moved work session joins the task of the same name in the new project. */
  tasks: TaskItem[];
  onClose: () => void;
  /** Saves the move; rejects with the reason when it was not saved. */
  onSave: (change: OutboxMove) => Promise<void>;
}

function errorText(err: unknown): string {
  return err instanceof Error ? err.message : String(err);
}

/** Moves a rejected entry to another project (e.g. its project was deleted on the website), then it is sent again. */
export const MoveEntryModal: React.FC<MoveEntryModalProps> = ({ item, tasks, onClose, onSave }) => {
  const { data: projects = [], isLoading, isError, error } = useProjects();
  const [projectId, setProjectId] = useState<number | "">("");
  const [saving, setSaving] = useState(false);
  const [saveError, setSaveError] = useState<string | null>(null);

  const choices = projects.filter((p) => p.id !== item.payload.project_id);
  const project = projects.find((p) => p.id === projectId) ?? null;
  const current = projects.find((p) => p.id === item.payload.project_id);
  const problem = moveProblem(item, project);
  const preview = project && !problem ? buildOutboxMove(item, project, tasks, () => "") : null;
  const joins = preview?.task_id && !preview.new_task ? tasks.find((t) => t.id === preview.task_id) : undefined;

  const currentText = current
    ? current.name
    : isLoading || isError
    ? `project #${item.payload.project_id}`
    : `project #${item.payload.project_id} (no longer on the website)`;

  const handleSave = async () => {
    if (!project || problem || saving) return;
    setSaving(true);
    setSaveError(null);
    try {
      await onSave(buildOutboxMove(item, project, tasks, () => crypto.randomUUID()));
    } catch (err) {
      setSaveError(errorText(err));
      setSaving(false);
    }
  };

  return (
    <EntryDialog
      icon={<FolderInput className="w-4 h-4" />}
      title="Move Rejected Entry"
      subtitle="Book this time under another project, then it is sent again"
      onClose={onClose}
      footer={
        <>
          <button type="button" onClick={onClose} className={cancelButtonClass}>
            Cancel
          </button>
          <button
            type="button"
            onClick={handleSave}
            disabled={!preview || saving}
            className="py-2 px-3.5 bg-emerald-500 hover:bg-emerald-400 disabled:opacity-40 disabled:cursor-not-allowed text-slate-950 font-bold rounded-xl text-xs transition-colors shadow-sm"
          >
            {saving ? "Moving…" : "Move & Sync"}
          </button>
        </>
      }
    >
      <RejectedEntrySummary item={item} />

      <div className="space-y-1.5">
        <div className="flex items-baseline justify-between gap-3">
          <span className="text-xs font-semibold text-slate-300">Move to</span>
          <span className="text-[11px] text-slate-500 truncate">Now in {currentText}</span>
        </div>
        {isError ? (
          <p className="text-[11px] text-rose-400">
            The projects could not be loaded: {errorText(error)}. Check the server in Settings, then try again.
          </p>
        ) : (
          <ProjectSelectCombobox
            projects={choices}
            selectedProjectId={projectId}
            onSelect={setProjectId}
            isLoading={isLoading}
          />
        )}
      </div>

      {project && preview && (
        <div className="p-3 rounded-xl bg-emerald-950/30 border border-emerald-500/20 flex items-start gap-2.5">
          <Info className="w-4 h-4 text-emerald-400 shrink-0 mt-0.5" />
          <div className="text-xs text-emerald-100 space-y-1">
            <p>
              {item.kind === "session"
                ? joins
                  ? `The work session moves to the task “${joins.title}” in ${project.name}.`
                  : `A new task “${preview.new_task?.title}” is made in ${project.name}, and the work session moves there.`
                : item.kind === "legacy_task"
                ? `It is sent under ${project.name}. On this computer it stays with its old task, because it is the old timer's total for that task.`
                : `It is sent under ${project.name}.`}
            </p>
            <p className="text-[11px] text-emerald-200/70">
              {preview.billable ? "Billable" : "Not billable"}, like {joins ? "that task" : "the project"}. Times, task
              name and notes stay as they are.
            </p>
          </div>
        </div>
      )}

      {saveError && <p className="text-[11px] text-rose-400">Not moved: {saveError}</p>}
    </EntryDialog>
  );
};
