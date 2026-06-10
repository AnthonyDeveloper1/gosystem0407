import { defineStore } from 'pinia'
import { ref } from 'vue'
import brandingApi from '@/services/branding'

export const useBrandingStore = defineStore('branding', () => {
  const sidebarCoverUrl = ref(null)
  const loaded = ref(false)

  function applyData(data) {
    sidebarCoverUrl.value = data?.sidebar_cover_url ?? null
    loaded.value = true
  }

  async function loadBranding({ force = false } = {}) {
    if (loaded.value && !force) return
    try {
      const { data } = await brandingApi.get()
      applyData(data.data ?? data)
    } catch {
      if (!loaded.value) {
        sidebarCoverUrl.value = null
        loaded.value = true
      }
    }
  }

  function setSidebarCoverUrl(url) {
    sidebarCoverUrl.value = url || null
    loaded.value = true
  }

  return {
    sidebarCoverUrl,
    loaded,
    loadBranding,
    applyData,
    setSidebarCoverUrl,
  }
})
