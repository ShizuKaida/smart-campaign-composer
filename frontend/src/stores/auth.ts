import { computed, ref } from 'vue'
import { defineStore } from 'pinia'

import { authApi } from '@/api/endpoints'
import type { User } from '@/api/types'

/** The logged-in marketer (Sanctum SPA session, D-61). */
export const useAuthStore = defineStore('auth', () => {
  const user = ref<User | null>(null)
  const initialized = ref(false)
  let pending: Promise<void> | null = null

  const isLoggedIn = computed(() => user.value !== null)

  /** Asks the backend who is logged in, once per page load. Any failure counts as logged out. */
  function init(): Promise<void> {
    if (initialized.value) {
      return Promise.resolve()
    }

    pending ??= authApi
      .me()
      .then((response) => {
        user.value = response.data
      })
      .catch(() => {
        user.value = null
      })
      .finally(() => {
        initialized.value = true
        pending = null
      })

    return pending
  }

  /** Throws ApiError (`invalid_credentials`, `too_many_attempts`, ...) for the login screen to show. */
  async function login(email: string, password: string): Promise<void> {
    user.value = (await authApi.login(email, password)).data
    initialized.value = true
  }

  async function logout(): Promise<void> {
    try {
      await authApi.logout()
    } finally {
      user.value = null
    }
  }

  /** Called when the backend answers 401: the session is gone. */
  function forget(): void {
    user.value = null
  }

  return { user, initialized, isLoggedIn, init, login, logout, forget }
})
