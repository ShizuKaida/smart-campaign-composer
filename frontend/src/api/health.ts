export type BackendHealth = 'up' | 'down'

/** Calls the backend's public health endpoint (D-61). */
export async function fetchBackendHealth(): Promise<BackendHealth> {
  try {
    const response = await fetch('/health', { headers: { Accept: 'application/json' } })

    return response.ok ? 'up' : 'down'
  } catch {
    return 'down'
  }
}
