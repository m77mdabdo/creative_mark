import '../css/app.css'
import { createInertiaApp, router } from '@inertiajs/react'
import { createRoot } from 'react-dom/client'
import type { ComponentType } from 'react'
import { pageView, start } from './tracking/tracking'

const pages = import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx', { eager: true })

createInertiaApp({
  title: title => title || 'Creative Mark',
  resolve: name => pages[`./pages/${name}.tsx`].default,
  setup({ el, App, props }) {
    if (el) createRoot(el).render(<App {...props} />)
  },
  progress: { color: '#EBBD6C', delay: 200 },
})

// Advertising tags (Marketing › Pixels and tags): load once consent allows, then report every page change.
start()
router.on('navigate', () => window.setTimeout(pageView, 0))
