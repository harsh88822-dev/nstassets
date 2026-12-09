import { Search, X } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import type { FormEvent } from 'react'
import { Button, Input } from '@/components/ui'
import { cn } from '@/lib/utils'

export function SearchField({
  value,
  onChange,
  placeholder,
  className,
}: {
  value: string
  onChange: (value: string) => void
  placeholder: string
  className?: string
}) {
  const [draft, setDraft] = useState(value)
  const onChangeRef = useRef(onChange)
  onChangeRef.current = onChange

  useEffect(() => {
    setDraft(value)
  }, [value])

  useEffect(() => {
    const timer = window.setTimeout(() => {
      if (draft !== value) onChangeRef.current(draft)
    }, 300)
    return () => window.clearTimeout(timer)
  }, [draft, value])

  function submit(event: FormEvent) {
    event.preventDefault()
    onChangeRef.current(draft.trim())
  }

  return (
    <form className={cn('flex w-full flex-col gap-2 sm:flex-row sm:items-center', className)} onSubmit={submit} role="search">
      <div className="relative min-w-0 flex-1">
        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted" aria-hidden="true" />
        <Input
          className="pr-10 pl-10"
          value={draft}
          onChange={(event) => setDraft(event.target.value)}
          placeholder={placeholder}
          type="search"
          enterKeyHint="search"
          aria-label={placeholder}
        />
        {draft && (
          <button
            type="button"
            className="absolute top-1/2 right-2 grid size-7 -translate-y-1/2 place-items-center rounded-md text-muted hover:bg-paper hover:text-ink"
            aria-label="Clear search"
            onClick={() => {
              setDraft('')
              onChangeRef.current('')
            }}
          >
            <X className="size-4" aria-hidden="true" />
          </button>
        )}
      </div>
      <Button className="w-full shrink-0 sm:w-auto" type="submit" variant="secondary">
        Search
      </Button>
    </form>
  )
}
