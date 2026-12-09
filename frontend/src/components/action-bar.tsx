import { Check, Eye, Pencil, Trash2, X } from 'lucide-react'
import { useEffect, useId, useRef, useState } from 'react'
import type { ButtonHTMLAttributes, ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { cn } from '@/lib/utils'

const iconActionClass =
  'relative inline-flex size-8 items-center justify-center rounded-md text-muted transition hover:bg-ink/8 hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ink/20 disabled:pointer-events-none disabled:opacity-40'

const dangerActionClass =
  'relative inline-flex size-8 items-center justify-center rounded-md text-[#8f2d2d]/80 transition hover:bg-[#8f2d2d]/10 hover:text-[#8f2d2d] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#8f2d2d]/25 disabled:pointer-events-none disabled:opacity-40'

function TooltipLabel({ id, label }: { id: string; label: string }) {
  return (
    <span
      id={id}
      role="tooltip"
      className="pointer-events-none absolute bottom-[calc(100%+6px)] left-1/2 z-30 -translate-x-1/2 whitespace-nowrap rounded-md bg-ink px-2 py-1 text-[11px] font-medium text-card opacity-0 shadow-sm transition duration-150 group-hover:opacity-100 group-focus-within:opacity-100"
    >
      {label}
      <span className="absolute left-1/2 top-full -translate-x-1/2 border-4 border-transparent border-t-ink" aria-hidden="true" />
    </span>
  )
}

export function ActionToolbar({ children, className }: { children: ReactNode; className?: string }) {
  return (
    <div
      className={cn(
        'inline-flex items-center gap-0.5 rounded-lg border border-line/80 bg-paper/70 p-0.5 shadow-[inset_0_1px_0_rgba(255,255,255,0.4)] dark:bg-paper/40',
        className,
      )}
    >
      {children}
    </div>
  )
}

export function IconActionLink({
  to,
  label,
  tone = 'default',
  children,
}: {
  to: string
  label: string
  tone?: 'default' | 'danger'
  children: ReactNode
}) {
  const id = useId()

  return (
    <Link
      to={to}
      aria-label={label}
      aria-describedby={id}
      className={cn('group', tone === 'danger' ? dangerActionClass : iconActionClass)}
    >
      <TooltipLabel id={id} label={label} />
      {children}
    </Link>
  )
}

export function IconActionButton({
  label,
  tone = 'default',
  children,
  className,
  ...props
}: {
  label: string
  tone?: 'default' | 'danger'
  children: ReactNode
} & ButtonHTMLAttributes<HTMLButtonElement>) {
  const id = useId()

  return (
    <button
      type="button"
      aria-label={label}
      aria-describedby={id}
      className={cn('group', tone === 'danger' ? dangerActionClass : iconActionClass, className)}
      {...props}
    >
      <TooltipLabel id={id} label={label} />
      {children}
    </button>
  )
}

export function DeleteConfirmBar({
  pending,
  onConfirm,
  onCancel,
  className,
}: {
  pending?: boolean
  onConfirm: () => void
  onCancel: () => void
  className?: string
}) {
  const confirmRef = useRef<HTMLButtonElement>(null)

  useEffect(() => {
    confirmRef.current?.focus()
  }, [])

  return (
    <div
      className={cn(
        'inline-flex items-center gap-1 rounded-lg border border-[#8f2d2d]/25 bg-[#8f2d2d]/8 px-1.5 py-0.5 text-[#8f2d2d]',
        className,
      )}
      role="group"
      aria-label="Confirm delete"
    >
      <span className="px-1 text-[11px] font-medium whitespace-nowrap">Delete?</span>
      <button
        ref={confirmRef}
        type="button"
        disabled={pending}
        aria-label={pending ? 'Deleting' : 'Confirm delete'}
        className="inline-flex size-7 items-center justify-center rounded-md bg-[#8f2d2d] text-white transition hover:bg-[#7a2424] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#8f2d2d]/35 disabled:opacity-50"
        onClick={onConfirm}
      >
        <Check className="size-3.5" aria-hidden="true" />
      </button>
      <button
        type="button"
        disabled={pending}
        aria-label="Cancel delete"
        className="inline-flex size-7 items-center justify-center rounded-md text-[#8f2d2d] transition hover:bg-[#8f2d2d]/12 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#8f2d2d]/25 disabled:opacity-50"
        onClick={onCancel}
      >
        <X className="size-3.5" aria-hidden="true" />
      </button>
    </div>
  )
}

export function RecordActionBar({
  viewTo,
  editTo,
  canEdit,
  canDelete,
  onDelete,
}: {
  viewTo: string
  editTo: string
  canEdit: boolean
  canDelete: boolean
  onDelete?: () => Promise<void>
}) {
  const [confirming, setConfirming] = useState(false)
  const [pending, setPending] = useState(false)

  if (confirming) {
    return (
      <DeleteConfirmBar
        pending={pending}
        onCancel={() => setConfirming(false)}
        onConfirm={() => {
          if (!onDelete) return
          setPending(true)
          void onDelete().finally(() => setPending(false))
        }}
      />
    )
  }

  return (
    <ActionToolbar>
      <IconActionLink to={viewTo} label="View">
        <Eye className="size-3.5" strokeWidth={1.75} aria-hidden="true" />
      </IconActionLink>
      {canEdit && (
        <IconActionLink to={editTo} label="Edit">
          <Pencil className="size-3.5" strokeWidth={1.75} aria-hidden="true" />
        </IconActionLink>
      )}
      {canDelete && onDelete && (
        <IconActionButton label="Delete" tone="danger" onClick={() => setConfirming(true)}>
          <Trash2 className="size-3.5" strokeWidth={1.75} aria-hidden="true" />
        </IconActionButton>
      )}
    </ActionToolbar>
  )
}

export function PageActionBar({
  backTo,
  viewTo,
  editTo,
  canView,
  canEdit,
  canDelete,
  confirmingDelete = false,
  onDelete,
  onCancelDelete,
}: {
  backTo: string
  viewTo?: string
  editTo?: string
  canView?: boolean
  canEdit?: boolean
  canDelete?: boolean
  confirmingDelete?: boolean
  onDelete?: () => void
  onCancelDelete?: () => void
}) {
  const showActions = canView || canEdit || canDelete

  return (
    <div className="mb-4 flex flex-wrap items-center gap-2">
      <Link
        to={backTo}
        className="inline-flex h-9 items-center rounded-lg border border-line bg-card px-3 text-xs font-medium text-ink transition hover:bg-paper"
      >
        Back to list
      </Link>
      {showActions && confirmingDelete && canDelete && onDelete ? (
        <DeleteConfirmBar
          onConfirm={onDelete}
          onCancel={() => onCancelDelete?.()}
        />
      ) : showActions ? (
        <ActionToolbar>
          {canView && viewTo && (
            <IconActionLink to={viewTo} label="View">
              <Eye className="size-3.5" strokeWidth={1.75} aria-hidden="true" />
            </IconActionLink>
          )}
          {canEdit && editTo && (
            <IconActionLink to={editTo} label="Edit">
              <Pencil className="size-3.5" strokeWidth={1.75} aria-hidden="true" />
            </IconActionLink>
          )}
          {canDelete && onDelete && (
            <IconActionButton label="Delete" tone="danger" onClick={onDelete}>
              <Trash2 className="size-3.5" strokeWidth={1.75} aria-hidden="true" />
            </IconActionButton>
          )}
        </ActionToolbar>
      ) : null}
    </div>
  )
}
