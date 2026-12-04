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
      <nav class="app__nav" :aria-label="tr.appTitle">
        <RouterLink :to="{ name: 'campaigns' }" class="app__link">{{
          tr.nav.campaigns
        }}</RouterLink>
        <RouterLink :to="{ name: 'dashboard' }" class="app__link">{{
          tr.nav.dashboard
        }}</RouterLink>
      </nav>
      <div class="app__user">
        <span class="app__name">{{ auth.user?.name }}</span>
        <ElButton @click="logout">{{ tr.auth.logout }}</ElButton>
      </div>
    </header>
    <main class="app__content">
      <!-- Keyed by path: moving to another campaign's step builds the page again instead of keeping the old campaign.
           A query change, such as removing ?generate=1, keeps the page. -->
      <RouterView v-slot="{ Component, route }">
        <component :is="Component" :key="route.path" />
      </RouterView>
    </main>
  </div>
</template>

<style scoped>
.app__bar {
  display: flex;
  flex-wrap: wrap;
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

.app__nav {
  display: flex;
  flex: 1;
  gap: 4px;
  min-width: 0;
  margin-left: 16px;
}

.app__link {
  display: inline-flex;
  align-items: center;
  min-height: 36px;
  padding: 0 12px;
  font-size: 14px;
  color: var(--el-text-color-regular);
  text-decoration: none;
  border-radius: var(--el-border-radius-base);
}

.app__link.router-link-active {
  font-weight: 600;
  color: var(--el-color-primary);
  background: var(--el-color-primary-light-9);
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
    flex: 1;
    font-size: 15px;
  }

  /* Own row under the title so the bar never overflows at 360 px. */
  .app__nav {
    flex: 1 0 100%;
    order: 3;
    margin-left: 0;
  }

  .app__link {
    flex: 1;
    justify-content: center;
    min-height: 40px;
  }

  .app__name {
    max-width: 90px;
    font-size: 13px;
  }
}

/* Wide enough for a main column and a side panel next to it (D-88). */
.app__content {
  max-width: 1280px;
  margin: 0 auto;
  padding: 24px 16px;
}

@media (max-width: 767px) {
  .app__content {
    padding: 16px 12px 24px;
  }
}
</style>
