"use client";

import React, { useEffect, useState } from "react";
import Button from "@/components/ui/button/Button";
import { Modal } from "@/components/ui/modal";
import { useModal } from "@/hooks/useModal";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import { PlusIcon } from "@/icons";
import {
  ApiError,
  PlatformSharingGroup,
  createSharingGroup,
  deleteSharingGroup,
  listSharingGroups,
  renameSharingGroup,
} from "@/lib/api";

// docs/adr.md ADR-045 #1 — this page manages the group entity itself
// (create/rename/delete/roster-view) only. Assigning an org TO a group
// happens on the Organization detail page's dropdown instead — the one
// actual-assign call site, not duplicated here.
export default function PlatformSharingGroupsManager() {
  const [groups, setGroups] = useState<PlatformSharingGroup[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);

  const { isOpen: isCreateOpen, openModal: openCreateModal, closeModal: closeCreateModal } = useModal();
  const [createName, setCreateName] = useState("");
  const [createError, setCreateError] = useState<string | null>(null);
  const [isSaving, setIsSaving] = useState(false);

  const [renamingGroup, setRenamingGroup] = useState<PlatformSharingGroup | null>(null);
  const [renameValue, setRenameValue] = useState("");
  const [renameError, setRenameError] = useState<string | null>(null);

  const [deletingGroup, setDeletingGroup] = useState<PlatformSharingGroup | null>(null);
  const [deleteConfirmText, setDeleteConfirmText] = useState("");
  const [deleteError, setDeleteError] = useState<string | null>(null);
  const [isDeleting, setIsDeleting] = useState(false);

  async function refresh() {
    setIsLoading(true);
    setListError(null);
    try {
      setGroups(await listSharingGroups());
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to load sharing groups.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    refresh();
  }, []);

  function openCreate() {
    setCreateName("");
    setCreateError(null);
    openCreateModal();
  }

  async function handleCreate() {
    setCreateError(null);
    setIsSaving(true);
    try {
      await createSharingGroup(createName.trim());
      closeCreateModal();
      await refresh();
    } catch (err) {
      setCreateError(err instanceof ApiError ? err.message : "Unable to create this group.");
    } finally {
      setIsSaving(false);
    }
  }

  function openRename(group: PlatformSharingGroup) {
    setRenamingGroup(group);
    setRenameValue(group.name);
    setRenameError(null);
  }

  async function handleRename() {
    if (!renamingGroup) return;
    setRenameError(null);
    setIsSaving(true);
    try {
      await renameSharingGroup(renamingGroup.id, renameValue.trim());
      setRenamingGroup(null);
      await refresh();
    } catch (err) {
      setRenameError(err instanceof ApiError ? err.message : "Unable to rename this group.");
    } finally {
      setIsSaving(false);
    }
  }

  function openDelete(group: PlatformSharingGroup) {
    setDeletingGroup(group);
    setDeleteConfirmText("");
    setDeleteError(null);
  }

  async function handleDelete() {
    if (!deletingGroup) return;
    setDeleteError(null);
    setIsDeleting(true);
    try {
      await deleteSharingGroup(deletingGroup.id);
      setDeletingGroup(null);
      await refresh();
    } catch (err) {
      setDeleteError(err instanceof ApiError ? err.message : "Unable to delete this group.");
    } finally {
      setIsDeleting(false);
    }
  }

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-end">
        <Button size="sm" startIcon={<PlusIcon />} onClick={openCreate}>
          New Sharing Group
        </Button>
      </div>

      {listError && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {listError}
        </div>
      )}

      {isLoading && <div className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">Loading…</div>}

      {!isLoading && groups.length === 0 && (
        <div className="rounded-xl border border-gray-200 bg-white p-5 text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
          No sharing groups yet — create one to let organizations share their knowledge library and role-play scenarios.
        </div>
      )}

      <div className="space-y-4">
        {groups.map((group) => (
          <div
            key={group.id}
            className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container"
          >
            <div className="flex flex-wrap items-start justify-between gap-4">
              <div>
                <h3 className="text-theme-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">{group.name}</h3>
                <p className="mt-1 text-theme-xs text-gray-400 dark:text-obsidian-outline">
                  {group.organizations.length} organization{group.organizations.length === 1 ? "" : "s"}
                </p>
              </div>
              <div className="flex items-center gap-2">
                <Button size="sm" variant="outline" onClick={() => openRename(group)}>
                  Rename
                </Button>
                <Button size="sm" variant="outline" onClick={() => openDelete(group)}>
                  Delete
                </Button>
              </div>
            </div>

            {group.organizations.length > 0 && (
              <ul className="mt-4 flex flex-wrap gap-2">
                {group.organizations.map((org) => (
                  <li
                    key={org.id}
                    className="rounded-full border border-gray-200 px-3 py-1 text-theme-xs text-gray-600 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant"
                  >
                    {org.name} <span className="text-gray-400 dark:text-obsidian-outline">({org.code})</span>
                  </li>
                ))}
              </ul>
            )}
          </div>
        ))}
      </div>

      <Modal isOpen={isCreateOpen} onClose={closeCreateModal} size="md" className="p-6">
        <h4 className="mb-5 text-lg font-medium text-gray-800 dark:text-white/90">New Sharing Group</h4>
        <div className="space-y-5">
          {createError && (
            <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {createError}
            </div>
          )}
          <div>
            <Label htmlFor="group-name">
              Group name <span className="text-error-500">*</span>
            </Label>
            <Input id="group-name" value={createName} onChange={(e) => setCreateName(e.target.value)} />
          </div>
          <div className="flex items-center justify-end gap-3">
            <Button size="sm" variant="outline" onClick={closeCreateModal}>
              Cancel
            </Button>
            <Button size="sm" onClick={handleCreate} disabled={isSaving || !createName.trim()}>
              {isSaving ? "Creating..." : "Create"}
            </Button>
          </div>
        </div>
      </Modal>

      <Modal isOpen={renamingGroup !== null} onClose={() => setRenamingGroup(null)} size="md" className="p-6">
        <h4 className="mb-5 text-lg font-medium text-gray-800 dark:text-white/90">Rename Sharing Group</h4>
        <div className="space-y-5">
          {renameError && (
            <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {renameError}
            </div>
          )}
          <div>
            <Label htmlFor="rename-group-name">
              Group name <span className="text-error-500">*</span>
            </Label>
            <Input id="rename-group-name" value={renameValue} onChange={(e) => setRenameValue(e.target.value)} />
          </div>
          <div className="flex items-center justify-end gap-3">
            <Button size="sm" variant="outline" onClick={() => setRenamingGroup(null)}>
              Cancel
            </Button>
            <Button size="sm" onClick={handleRename} disabled={isSaving || !renameValue.trim()}>
              {isSaving ? "Saving..." : "Save"}
            </Button>
          </div>
        </div>
      </Modal>

      {/* docs/adr.md ADR-045 #2 — type-to-confirm, not a plain confirm, since
          delete detaches every member org at once. */}
      <Modal isOpen={deletingGroup !== null} onClose={() => setDeletingGroup(null)} size="md" className="p-6">
        <h4 className="mb-3 text-lg font-medium text-gray-800 dark:text-white/90">Delete “{deletingGroup?.name}”?</h4>
        <p className="mb-4 text-sm text-gray-500 dark:text-gray-400">
          {deletingGroup && deletingGroup.organizations.length > 0
            ? `This detaches all ${deletingGroup.organizations.length} member organization${
                deletingGroup.organizations.length === 1 ? "" : "s"
              } from this group at once. They stay active, just ungrouped.`
            : "This group has no members. This cannot be undone."}
        </p>
        <div className="space-y-5">
          {deleteError && (
            <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {deleteError}
            </div>
          )}
          <div>
            <Label htmlFor="delete-confirm">
              Type <span className="font-semibold">{deletingGroup?.name}</span> to confirm
            </Label>
            <Input id="delete-confirm" value={deleteConfirmText} onChange={(e) => setDeleteConfirmText(e.target.value)} />
          </div>
          <div className="flex items-center justify-end gap-3">
            <Button size="sm" variant="outline" onClick={() => setDeletingGroup(null)}>
              Cancel
            </Button>
            <Button
              size="sm"
              onClick={handleDelete}
              disabled={isDeleting || deleteConfirmText !== deletingGroup?.name}
            >
              {isDeleting ? "Deleting..." : "Delete Group"}
            </Button>
          </div>
        </div>
      </Modal>
    </div>
  );
}
