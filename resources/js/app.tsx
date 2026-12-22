import '../css/app.css'
import { createInertiaApp, router } from '@inertiajs/react'
import { createRoot } from 'react-dom/client'
import type { ComponentType } from 'react'
import { pageView, start } from './tracking/tracking'

// ContentPage renders the home page and every CMS page, so it ships with the app: splitting it off measured slower
// on mobile. The other pages (consultation, landing, case study, ...) load on demand as their own small chunks.
const contentPages = import.meta.glob<{ default: ComponentType }>('./pages/ContentPage.tsx', { eager: true })
const otherPages = import.meta.glob<{ default: ComponentType }>(['./pages/**/*.tsx', '!./pages/ContentPage.tsx'])

createInertiaApp({
  title: title => title || 'Creative Mark',
  resolve: async name => {
    const path = `./pages/${name}.tsx`
    return (contentPages[path] ?? await otherPages[path]()).default
  },
  setup({ el, App, props }) {
    if (el) createRoot(el).render(<App {...props} />)
    retireHeroShell()
  },
  progress: { color: '#EBBD6C', delay: 200 },
})

// Advertising tags (Marketing › Pixels and tags): load once consent allows, then report every page change.
start()
router.on('navigate', () => window.setTimeout(pageView, 0))

/**
 * The server paints the opening hero photo (partials/hero-shell.blade.php) so the first screen does not wait for this
 * script. Once React's hero shows the same photo, the painted copy fades out and is removed.
 */
function retireHeroShell() {
  const shell = document.getElementById('cm-hero-shell')
  if (!shell) return

  const retire = () => {
    shell.style.transition = 'opacity .4s ease'
    shell.style.opacity = '0'
    window.setTimeout(() => shell.remove(), 450)
  }
  const waitForHero = (tries: number) => {
    const photo = document.querySelector<HTMLImageElement>('[data-type="hero"] img')
    if (photo) photo.decode().catch(() => undefined).then(retire)
    else if (tries > 0) requestAnimationFrame(() => waitForHero(tries - 1))
    else retire()
  }
  requestAnimationFrame(() => waitForHero(60))
}
