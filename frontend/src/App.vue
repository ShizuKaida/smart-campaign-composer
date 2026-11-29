<script setup lang="ts">
import { RouterLink, RouterView, useRouter } from 'vue-router'

import { tr } from '@/locale/tr'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const router = useRouter()

async function logout() {
  try {
    await auth.logout()
  } catch {
    // The store forgets the user even when the request fails, so go to the login screen anyway.
  }

  await router.push({ name: 'login' })
}
</script>

<template>
  <div class="app">
    <header v-if="auth.isLoggedIn" class="app__bar">
      <RouterLink :to="{ name: 'campaigns' }" class="app__title">{{ tr.appTitle }}</RouterLink>
      <div class="app__user">
        <span class="app__name">{{ auth.user?.name }}</span>
        <ElButton @click="logout">{{ tr.auth.logout }}</ElButton>
      </div>
    </header>
    <main class="app__content">
      <RouterView />
    </main>
  </div>
</template>

<style scoped>
.app__bar {
  display: flex;
  flex-wrap: nowrap;
  gap: 8px;
  align-items: center;
  justify-content: space-between;
  padding: 12px 24px;
  background: var(--el-bg-color);
  border-bottom: 1px solid var(--el-border-color-light);
}

.app__title {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-size: 18px;
  font-weight: 600;
  color: var(--el-color-primary);
  text-decoration: none;
}

.app__user {
  display: flex;
  flex-shrink: 0;
  gap: 12px;
  align-items: center;
}

.app__name {
  max-width: 200px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

@media (max-width: 767px) {
  .app__bar {
    padding: 8px 12px;
  }

  .app__title {
    font-size: 15px;
  }

  .app__name {
    max-width: 90px;
    font-size: 13px;
  }
}

.app__content {
  max-width: 960px;
  margin: 0 auto;
  padding: 24px 16px;
}

@media (max-width: 767px) {
  .app__content {
    padding: 16px 12px 24px;
  }
}
</style>
