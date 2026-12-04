<script setup lang="ts">
import { computed, ref } from 'vue'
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
// Fields the server rejected; empty fields are caught before the request.
const serverFields = ref<string[]>([])
const submitted = ref(false)

const emailError = computed(() =>
  submitted.value && email.value.trim() === ''
    ? tr.auth.emailRequired
    : serverFields.value.includes('email')
      ? tr.auth.emailInvalid
      : '',
)
const passwordError = computed(() =>
  submitted.value && password.value === ''
    ? tr.auth.passwordRequired
    : serverFields.value.includes('password')
      ? tr.errors.validation_failed
      : '',
)

/** Only paths inside the app: `//host` would point to another site. */
function isAppPath(path: unknown): path is string {
  return typeof path === 'string' && path.startsWith('/') && !path.startsWith('//')
}

async function submit() {
  submitted.value = true
  error.value = null
  serverFields.value = []

  if (emailError.value !== '' || passwordError.value !== '') {
    return
  }

  submitting.value = true

  try {
    await auth.login(email.value, password.value)
    const redirect = route.query.redirect
    await router.push(isAppPath(redirect) ? redirect : { name: 'campaigns' })
  } catch (e) {
    const apiError = toApiError(e)
    serverFields.value = Object.keys(apiError.fieldErrors)
    // A field error is shown under its field; the box is for everything else.
    error.value =
      serverFields.value.length > 0 ? null : errorMessage(apiError.code, apiError.params)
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
        <ElFormItem :label="tr.auth.email" :class="{ 'is-error': emailError }">
          <ElInput v-model="email" type="email" autocomplete="username" />
          <div v-if="emailError" class="login__field-error" role="alert">{{ emailError }}</div>
        </ElFormItem>
        <ElFormItem :label="tr.auth.password" :class="{ 'is-error': passwordError }">
          <ElInput
            v-model="password"
            type="password"
            autocomplete="current-password"
            show-password
          />
          <div v-if="passwordError" class="login__field-error" role="alert">
            {{ passwordError }}
          </div>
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

.login__field-error {
  width: 100%;
  font-size: 13px;
  color: var(--el-color-danger);
}

.login__submit {
  width: 100%;
}
</style>
