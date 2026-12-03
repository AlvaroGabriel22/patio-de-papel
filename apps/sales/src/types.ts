export interface Day {
  day: number
  title: string
  skill: string
  learns: string
  image: string | null
}

export interface Block {
  type: string
  data: Record<string, unknown>
}

export interface Offer {
  slug: string
  title: string
  price_cents: number
  compare_cents: number | null
  checkout_url: string
  countdown_until: string | null
  blocks: Block[]
  days: Day[]
  updated_at: string | null
  tracking?: { meta_pixel_id: string | null }
}

export interface HeroData {
  eyebrow?: string
  headline: string
  highlight?: string
  sub?: string
  cta: string
  image?: string | null
  trust?: string[]
  tags?: string[]
}
export interface KitItem { image: string; name: string; tags?: string; pages?: number | null; badge?: string; value?: string }
export interface KitsData extends SectionData { items: KitItem[] }
export interface MomentsData extends SectionData { items: { image: string; label: string }[] }
export interface BumpData { enabled: string; eyebrow?: string; title: string; price_text: string; tags?: string; image?: string | null; text?: string }
export interface SectionData { title: string; sub?: string }
export interface SkillsData extends SectionData { items: { icon: string; title: string; text: string }[] }
export interface HowData extends SectionData { steps: { title: string; text: string }[] }
export interface GalleryData extends SectionData { images: { src: string; alt: string; width?: number; height?: number }[] }
export interface BonusData extends SectionData { items: { title: string; text: string; image?: string }[] }
export interface TestimonialsData extends SectionData { items: { name: string; text: string; image?: string }[] }
export interface PricingData extends SectionData { includes?: string[]; cta: string; note?: string; countdown_label?: string }
export interface GuaranteeData extends SectionData { text: string }
export interface FaqData extends SectionData { items: { q: string; a: string }[] }
export interface ListData extends SectionData { items: string[] }
export interface ProofsData extends GalleryData { caption?: string }
