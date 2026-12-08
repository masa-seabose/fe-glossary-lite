import { createApp } from 'vue'
import App from './App.vue'
import './style.css'

async function mount() {
  const path = window.location.pathname.replace(/\/$/, '')
  if (/^\/manage-[a-f0-9]{32}$/.test(path)) {
    const apiBase = `/api${path}`
    const response = await fetch(`${apiBase}/session`, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
      signal: AbortSignal.timeout(5000),
    }).catch(() => null)
    if (response?.ok) {
      const { default: AdminApp } = await import('./AdminApp.vue')
      createApp(AdminApp, { apiBase }).mount('#app')
      return
    }
  }
  createApp(App).mount('#app')
}

void mount()
