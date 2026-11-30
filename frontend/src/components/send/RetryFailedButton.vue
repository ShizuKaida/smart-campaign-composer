<script setup lang="ts">
import { ref } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'

import { sendApi } from '@/api/endpoints'
import { toApiError } from '@/api/http'
import { errorMessage, formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'

const props = defineProps<{ campaignId: string; count: number }>()
const emit = defineEmits<{ retried: [count: number] }>()

const loading = ref(false)
const error = ref<string | null>(null)

/** Gives the messages that ran out of attempts a new round after a confirmation (D-18). */
async function retry() {
  if (loading.value) {
    return
  }

  try {
    await ElMessageBox.confirm(
      formatText(tr.sendStep.retryConfirm, { count: props.count }),
      tr.sendStep.retryConfirmTitle,
      {
        confirmButtonText: tr.sendStep.retryConfirmTitle,
        cancelButtonText: tr.common.cancel,
        type: 'warning',
      },
    )
  } catch {
    return
  }

  loading.value = true
  error.value = null

  try {
    const response = await sendApi.retryFailed(props.campaignId)
    ElMessage.success(formatText(tr.sendStep.retried, { count: response.data.retried }))
    emit('retried', response.data.retried)
  } catch (e) {
    const apiError = toApiError(e)
    error.value = errorMessage(apiError.code, apiError.params)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="retry">
    <ElButton type="warning" plain :loading="loading" class="retry__button" @click="retry">
      {{
        loading ? tr.sendStep.retrying : formatText(tr.sendStep.retryFailed, { count: props.count })
      }}
    </ElButton>
    <p class="retry__hint">{{ tr.sendStep.retryFailedHint }}</p>
    <p v-if="error" class="retry__error" role="alert">{{ error }}</p>
  </div>
</template>

<style scoped>
.retry__hint,
.retry__error {
  margin: 6px 0 0;
  font-size: 12px;
  line-height: 1.4;
  color: var(--el-text-color-secondary);
}

.retry__error {
  color: var(--el-color-danger);
}

@media (max-width: 767px) {
  .retry__button {
    width: 100%;
  }
}
</style>
