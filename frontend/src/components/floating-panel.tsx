import { useLayoutEffect, useRef, useState } from 'react'
import type { CSSProperties, ReactNode, RefObject } from 'react'
import { createPortal } from 'react-dom'

export function FloatingPanel({
  anchorRef,
  open,
  width,
  minWidth,
  className,
  children,
}: {
  anchorRef: RefObject<HTMLElement | null>
  open: boolean
  width?: number
  minWidth?: number
  className?: string
  children: ReactNode
}) {
  const panelRef = useRef<HTMLDivElement>(null)
  const [style, setStyle] = useState<CSSProperties>({ position: 'fixed', visibility: 'hidden' })

  useLayoutEffect(() => {
    if (!open) return

    function place() {
      const anchor = anchorRef.current
      const panel = panelRef.current
      if (!anchor || !panel) return

      const rect = anchor.getBoundingClientRect()
      const gap = 6
      const margin = 8
      const viewportWidth = window.innerWidth
      const viewportHeight = window.innerHeight
      const panelWidth = Math.min(
        Math.max(width ?? rect.width, minWidth ?? 0, rect.width),
        viewportWidth - margin * 2,
      )
      const panelHeight = panel.offsetHeight
      let left = rect.left
      if (left + panelWidth > viewportWidth - margin) left = viewportWidth - panelWidth - margin
      if (left < margin) left = margin

      const below = rect.bottom + gap
      const above = rect.top - gap - panelHeight
      const fitsBelow = below + panelHeight <= viewportHeight - margin
      const top = !fitsBelow && above >= margin ? above : Math.min(below, Math.max(margin, viewportHeight - panelHeight - margin))

      setStyle({
        position: 'fixed',
        top,
        left,
        width: panelWidth,
        zIndex: 80,
        visibility: 'visible',
      })
    }

    place()
    window.addEventListener('resize', place)
    window.addEventListener('scroll', place, true)
    return () => {
      window.removeEventListener('resize', place)
      window.removeEventListener('scroll', place, true)
    }
  }, [anchorRef, minWidth, open, width])

  if (!open) return null

  return createPortal(
    <div ref={panelRef} data-floating-panel="" className={className} style={style}>
      {children}
    </div>,
    document.body,
  )
}

export function isInsideFloatingPanel(target: EventTarget | null): boolean {
  return target instanceof Element && Boolean(target.closest('[data-floating-panel]'))
}
