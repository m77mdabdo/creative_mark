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
  },
  progress: { color: '#EBBD6C', delay: 200 },
})

// Advertising tags (Marketing › Pixels and tags): load once consent allows, then report every page change.
start()
router.on('navigate', () => window.setTimeout(pageView, 0))
