import { forwardRef } from 'react'
import { track } from '../lib/track'

interface Props {
  href: string
  location: string
  children: React.ReactNode
  className?: string
}

/** Todo CTA leva ao checkout da Kiwify com os UTMs da página (href já vem montado). */
export const CtaLink = forwardRef<HTMLAnchorElement, Props>(function CtaLink({ href, location, children, className = '' }, ref) {
  return (
    <a ref={ref} href={href} className={`btn-cta ${className}`} onClick={() => track('InitiateCheckout', { location })}>
      {children}
      <svg viewBox="0 0 20 20" className="h-5 w-5 shrink-0" aria-hidden="true">
        <path d="M4 10h11m-4-5 5 5-5 5" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" />
      </svg>
    </a>
  )
})
