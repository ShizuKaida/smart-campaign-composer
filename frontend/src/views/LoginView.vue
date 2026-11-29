<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { toApiError } from '@/api/http'

import { errorMessage } from '@/locale/messages'
import { tr } from '@/locale/tr'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const email = ref('')
const password = ref('')
const submitting = ref(false)
const error = ref<string | null>(null)

/** Only paths inside the app: `//host` would point to another site. */
function isAppPath(path: unknown): path is string {
  return typeof path === 'string' && path.startsWith('/') && !path.startsWith('//')
}

async function submit() {
  submitting.value = true
  error.value = null

  try {
    await auth.login(email.value, password.value)
    const redirect = route.query.redirect
    await router.push(isAppPath(redirect) ? redirect : { name: 'campaigns' })
  } catch (e) {
    const apiError = toApiError(e)
    error.value = errorMessage(apiError.code, apiError.params)
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div class="login">
    <ElCard class="login__card">
      <template #header>
        <h1 class="login__title">{{ tr.auth.title }}</h1>
      </template>
      <ElAlert
        v-if="error"
        :title="error"
        type="error"
        show-icon
        :closable="false"
        class="login__error"
      />
      <ElForm label-position="top" @submit.prevent="submit">
        <ElFormItem :label="tr.auth.email">
          <ElInput v-model="email" type="email" autocomplete="username" />
        </ElFormItem>
        <ElFormItem :label="tr.auth.password">
          <ElInput
            v-model="password"
            type="password"
            autocomplete="current-password"
            show-password
          />
        </ElFormItem>
        <ElButton
          type="primary"
          native-type="submit"
          :loading="submitting"
          :disabled="submitting"
          class="login__submit"
        >
          {{ tr.auth.submit }}
        </ElButton>
      </ElForm>
    </ElCard>
  </div>
</template>

<style scoped>
.login {
  display: flex;
  justify-content: center;
  padding-top: 48px;
}

.login__card {
  width: 100%;
  max-width: 400px;
}

.login__title {
  margin: 0;
  font-size: 20px;
}

.login__error {
  margin-bottom: 16px;
}

.login__submit {
  width: 100%;
}
</style>
