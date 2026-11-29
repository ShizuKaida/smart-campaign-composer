import { ref } from 'vue'
import { defineStore } from 'pinia'

import { catalogApi } from '@/api/endpoints'
import type { Catalog } from '@/api/types'

/** What a segment rule can query (D-68). Loaded once; it does not change while the app runs. */
export const useCatalogStore = defineStore('catalog', () => {
  const catalog = ref<Catalog | null>(null)
  let pending: Promise<Catalog> | null = null

  function load(): Promise<Catalog> {
    if (catalog.value !== null) {
      return Promise.resolve(catalog.value)
    }

    pending ??= catalogApi
      .get()
      .then((response) => (catalog.value = response.data))
      .finally(() => {
        pending = null
      })

    return pending
  }

  return { catalog, load }
})
