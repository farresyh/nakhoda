"use client";

import React, { useEffect, useState } from "react";
import {
  Table,
  TableBody,
  TableCell,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import TableSkeletonRows from "@/components/ui/table/TableSkeletonRows";
import DataTableContainer from "@/components/common/DataTableContainer";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import { Modal } from "@/components/ui/modal";
import { useModal } from "@/hooks/useModal";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import TextArea from "@/components/form/input/TextArea";
import { EyeIcon, PencilIcon, PlusIcon } from "@/icons";
import {
  ApiError,
  Product,
  ProductInput,
  createProduct,
  listProducts,
  setProductStatus,
  updateProduct,
} from "@/lib/api";
import { useAuth } from "@/context/AuthContext";

const emptyForm: ProductInput = {
  name: "",
  provider_reference: "",
  product_code: "",
  description: "",
  effective_date: "",
};

export default function ProductsManager() {
  const { user } = useAuth();
  const [products, setProducts] = useState<Product[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);

  const { isOpen, openModal, closeModal } = useModal();
  const [editingProduct, setEditingProduct] = useState<Product | null>(null);
  const [isViewOnly, setIsViewOnly] = useState(false);
  const [form, setForm] = useState<ProductInput>(emptyForm);
  const [formError, setFormError] = useState<string | null>(null);
  const [isSaving, setIsSaving] = useState(false);
  const [pendingStatusId, setPendingStatusId] = useState<number | null>(null);

  async function refresh() {
    setIsLoading(true);
    setListError(null);
    try {
      setProducts(await listProducts());
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to load products.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    refresh();
  }, []);

  function openCreateModal() {
    setEditingProduct(null);
    setIsViewOnly(false);
    setForm(emptyForm);
    setFormError(null);
    openModal();
  }

  function openEditModal(product: Product, viewOnly = false) {
    setEditingProduct(product);
    setIsViewOnly(viewOnly);
    setForm({
      name: product.name,
      provider_reference: product.provider_reference ?? "",
      product_code: product.product_code ?? "",
      description: product.description ?? "",
      effective_date: product.effective_date ?? "",
    });
    setFormError(null);
    openModal();
  }

  async function handleSubmit() {
    setFormError(null);
    setIsSaving(true);
    try {
      if (editingProduct) {
        await updateProduct(editingProduct.id, form);
      } else {
        await createProduct(form);
      }
      closeModal();
      await refresh();
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : "Unable to save product.");
    } finally {
      setIsSaving(false);
    }
  }

  async function toggleStatus(product: Product) {
    setPendingStatusId(product.id);
    try {
      const nextStatus = product.status === "active" ? "inactive" : "active";
      const updated = await setProductStatus(product.id, nextStatus);
      setProducts((prev) => prev.map((p) => (p.id === updated.id ? updated : p)));
    } catch {
      // Surfaced via the list still showing the old status; a retry is one click away.
    } finally {
      setPendingStatusId(null);
    }
  }

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-end">
        <Button size="sm" startIcon={<PlusIcon />} onClick={openCreateModal}>
          Add Product
        </Button>
      </div>

      {listError && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {listError}
        </div>
      )}

      {/* Desktop/tablet: table. MASTER.md §11 — mobile gets its own stacked-card
          layout below instead of horizontal-scroll, per ADR-047's locked decision
          (Products was the named proof-of-concept for this pattern). */}
      <div className="hidden md:block">
        <DataTableContainer>
          <Table>
            <TableHeader className="border-b border-gray-100 dark:border-obsidian-outline-variant">
              <TableRow>
                <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Name
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Product Code
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Provider Reference
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Status
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Actions
                </TableCell>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
              {isLoading && <TableSkeletonRows columns={5} />}
              {!isLoading && products.length === 0 && (
                <TableRow>
                  <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                    No products yet — add the first one to make it available for knowledge items.
                  </TableCell>
                </TableRow>
              )}
              {products.map((product) => {
                const isShared = product.organization_id !== user?.organization_id;
                return (
                <TableRow key={product.id}>
                  <TableCell className="px-5 py-4 text-start">
                    <span className="block font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                      {product.name}
                    </span>
                    {product.description && (
                      <span className="block max-w-md truncate text-gray-700 text-theme-xs dark:text-obsidian-on-surface-variant">
                        {product.description}
                      </span>
                    )}
                    {isShared && (
                      <Badge size="sm" color="info">
                        {`Shared — ${product.organization?.display_name ?? "another org"}'s library`}
                      </Badge>
                    )}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-gray-700 text-start text-theme-sm dark:text-obsidian-on-surface-variant">
                    {product.product_code ?? "—"}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-gray-700 text-start text-theme-sm dark:text-obsidian-on-surface-variant">
                    {product.provider_reference ?? "—"}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <Badge size="sm" color={product.status === "active" ? "success" : "light"}>
                      {product.status === "active" ? "Active" : "Inactive"}
                    </Badge>
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    {isShared ? (
                      <button
                        onClick={() => openEditModal(product, true)}
                        className="inline-flex items-center gap-1 text-gray-500 hover:text-brand-800 dark:hover:text-brand-500 text-theme-xs dark:text-obsidian-on-surface-variant"
                        title="View (read-only — owned by another organization in your sharing group)"
                      >
                        <EyeIcon className="size-4" /> View
                      </button>
                    ) : (
                      <div className="flex items-center gap-3">
                        <button
                          onClick={() => openEditModal(product)}
                          className="text-gray-500 hover:text-brand-800 dark:hover:text-brand-500 dark:text-obsidian-on-surface-variant"
                          title="Edit"
                        >
                          <PencilIcon />
                        </button>
                        <button
                          onClick={() => toggleStatus(product)}
                          disabled={pendingStatusId === product.id}
                          className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline disabled:opacity-50"
                        >
                          {product.status === "active" ? "Deactivate" : "Activate"}
                        </button>
                      </div>
                    )}
                  </TableCell>
                </TableRow>
                );
              })}
            </TableBody>
          </Table>
        </DataTableContainer>
      </div>

      {/* Mobile: stacked cards instead of a horizontally-scrolled table. */}
      <div className="space-y-3 md:hidden">
        {isLoading &&
          Array.from({ length: 3 }).map((_, i) => (
            <div key={i} className="h-24 animate-pulse rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container" />
          ))}
        {!isLoading && products.length === 0 && (
          <p className="rounded-lg border border-gray-200 bg-white px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
            No products yet — add the first one to make it available for knowledge items.
          </p>
        )}
        {products.map((product) => {
          const isShared = product.organization_id !== user?.organization_id;
          return (
            <div
              key={product.id}
              className="rounded-lg border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container"
            >
              <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                  <p className="truncate font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">{product.name}</p>
                  {product.product_code && (
                    <p className="mt-0.5 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">Code: {product.product_code}</p>
                  )}
                </div>
                <Badge size="sm" color={product.status === "active" ? "success" : "light"}>
                  {product.status === "active" ? "Active" : "Inactive"}
                </Badge>
              </div>
              {product.provider_reference && (
                <p className="mt-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                  Provider ref: {product.provider_reference}
                </p>
              )}
              {isShared && (
                <div className="mt-2">
                  <Badge size="sm" color="info">
                    {`Shared — ${product.organization?.display_name ?? "another org"}'s library`}
                  </Badge>
                </div>
              )}
              <div className="mt-3 flex items-center gap-4 border-t border-gray-100 pt-3 dark:border-obsidian-outline-variant">
                {isShared ? (
                  <button
                    onClick={() => openEditModal(product, true)}
                    className="inline-flex items-center gap-1 text-gray-500 hover:text-brand-800 dark:hover:text-brand-500 text-theme-xs dark:text-obsidian-on-surface-variant"
                    title="View (read-only — owned by another organization in your sharing group)"
                  >
                    <EyeIcon className="size-4" /> View
                  </button>
                ) : (
                  <>
                    <button
                      onClick={() => openEditModal(product)}
                      className="inline-flex items-center gap-1 text-gray-500 hover:text-brand-800 dark:hover:text-brand-500 text-theme-xs dark:text-obsidian-on-surface-variant"
                    >
                      <PencilIcon className="size-4" /> Edit
                    </button>
                    <button
                      onClick={() => toggleStatus(product)}
                      disabled={pendingStatusId === product.id}
                      className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline disabled:opacity-50"
                    >
                      {product.status === "active" ? "Deactivate" : "Activate"}
                    </button>
                  </>
                )}
              </div>
            </div>
          );
        })}
      </div>

      <Modal isOpen={isOpen} onClose={closeModal} size="md" className="p-6">
        <h4 className="mb-5 text-lg font-medium text-gray-800 dark:text-white/90">
          {isViewOnly ? "View Product" : editingProduct ? "Edit Product" : "Add Product"}
        </h4>
        {isViewOnly && editingProduct && (
          <div className="mb-4">
            <Badge size="sm" color="info">
              {`Shared — ${editingProduct.organization?.display_name ?? "another org"}'s library`}
            </Badge>
          </div>
        )}
        <div className="space-y-5">
          {formError && (
            <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {formError}
            </div>
          )}
          <div>
            <Label htmlFor="product-name">
              Name <span className="text-error-500">*</span>
            </Label>
            <Input
              id="product-name"
              value={form.name}
              disabled={isViewOnly}
              onChange={(e) => setForm({ ...form, name: e.target.value })}
            />
          </div>
          <div className="grid grid-cols-2 gap-4">
            <div>
              <Label htmlFor="product-code">Product Code</Label>
              <Input
                id="product-code"
                value={form.product_code ?? ""}
                disabled={isViewOnly}
                onChange={(e) => setForm({ ...form, product_code: e.target.value })}
              />
            </div>
            <div>
              <Label htmlFor="product-effective-date">Effective Date</Label>
              <Input
                id="product-effective-date"
                type="date"
                value={form.effective_date ?? ""}
                disabled={isViewOnly}
                onChange={(e) => setForm({ ...form, effective_date: e.target.value })}
              />
            </div>
          </div>
          <div>
            <Label htmlFor="product-provider">Provider Reference</Label>
            <Input
              id="product-provider"
              value={form.provider_reference ?? ""}
              disabled={isViewOnly}
              onChange={(e) => setForm({ ...form, provider_reference: e.target.value })}
            />
          </div>
          <div>
            <Label htmlFor="product-description">Description</Label>
            <TextArea
              value={form.description ?? ""}
              disabled={isViewOnly}
              onChange={(value) => setForm({ ...form, description: value })}
            />
          </div>
          <div className="flex items-center justify-end gap-3">
            <Button size="sm" variant="outline" onClick={closeModal}>
              {isViewOnly ? "Close" : "Cancel"}
            </Button>
            {!isViewOnly && (
              <Button size="sm" onClick={handleSubmit} disabled={isSaving || !form.name.trim()}>
                {isSaving ? "Saving..." : "Save"}
              </Button>
            )}
          </div>
        </div>
      </Modal>
    </div>
  );
}
