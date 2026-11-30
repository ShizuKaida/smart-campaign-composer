import { createRouter, createWebHistory } from 'vue-router'

import { useAuthStore } from '@/stores/auth'

declare module 'vue-router' {
  interface RouteMeta {
    /** Only for logged-in users (D-60); others are sent to the login screen. */
    requiresAuth?: boolean
    /** Only for logged-out users, such as the login screen. */
    guestOnly?: boolean
  }
}

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/login',
      name: 'login',
      component: () => import('@/views/LoginView.vue'),
      meta: { guestOnly: true },
    },
    { path: '/', redirect: { name: 'campaigns' } },
    {
      path: '/campaigns',
      name: 'campaigns',
      component: () => import('@/views/CampaignListView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/campaigns/new',
      name: 'campaign-new',
      component: () => import('@/views/CampaignBriefView.vue'),
      meta: { requiresAuth: true },
    },
    {
      // `?generate=1` asks the page to start generating the rule right away (used after step 1).
      path: '/campaigns/:id/audience',
      name: 'campaign-audience',
      component: () => import('@/views/CampaignAudienceView.vue'),
      props: true,
      meta: { requiresAuth: true },
    },
    {
      // `?generate=1` asks the page to generate the missing channels right away (used by "İçeriğe geç").
      path: '/campaigns/:id/content',
      name: 'campaign-content',
      component: () => import('@/views/CampaignContentView.vue'),
      props: true,
      meta: { requiresAuth: true },
    },
    {
      path: '/campaigns/:id/review',
      name: 'campaign-review',
      component: () => import('@/views/CampaignReviewView.vue'),
      props: true,
      meta: { requiresAuth: true },
    },
    {
      // Sending speed, system state and the latest approved campaigns, refreshed every second (D-14, D-85).
      path: '/dashboard',
      name: 'dashboard',
      component: () => import('@/views/DashboardView.vue'),
      meta: { requiresAuth: true },
    },
    { path: '/:pathMatch(.*)*', redirect: { name: 'campaigns' } },
  ],
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()
  await auth.init()

  if (to.meta.requiresAuth && !auth.isLoggedIn) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  if (to.meta.guestOnly && auth.isLoggedIn) {
    return { name: 'campaigns' }
  }
})

export default router
