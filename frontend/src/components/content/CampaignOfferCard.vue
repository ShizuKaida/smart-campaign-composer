<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { InfoFilled } from '@element-plus/icons-vue'

import { campaignApi } from '@/api/endpoints'
import { toApiError } from '@/api/http'
import type { Campaign, CampaignOffer, OfferType } from '@/api/types'
import { errorMessage } from '@/locale/messages'
import { tr } from '@/locale/tr'

/** The same bounds the backend checks (D-92). */
const MAX_PERCENT = 90
const MAX_BUY = 10
const OFFER_TYPES: OfferType[] = ['none', 'percent', 'buy_x_pay_y']

const props = defineProps<{
  campaign: Campaign
  readonly?: boolean
  /** Claude is writing a channel: the row stays in place, but cannot be changed or saved until it is done. */
  disabled?: boolean
}>()
const emit = defineEmits<{ 'update:campaign': [campaign: Campaign]; dirty: [dirty: boolean] }>()

const type = ref<OfferType>(props.campaign.offer.type)
const percent = ref(props.campaign.offer.percent ?? 15)
const buy = ref(props.campaign.offer.buy ?? 3)
const pay = ref(props.campaign.offer.pay ?? 2)
const saving = ref(false)
const error = ref<string | null>(null)
const saved = ref(false)

/** The offer as it would be stored: only the numbers of the chosen type. */
const current = computed<CampaignOffer>(() => ({
  type: type.value,
  percent: type.value === 'percent' ? percent.value : null,
  buy: type.value === 'buy_x_pay_y' ? buy.value : null,
  pay: type.value === 'buy_x_pay_y' ? pay.value : null,
}))

function sameOffer(a: CampaignOffer, b: CampaignOffer): boolean {
  return a.type === b.type && a.percent === b.percent && a.buy === b.buy && a.pay === b.pay
}

/** Like the link row: an unsaved or still saving offer keeps the page from being left silently. */
const dirty = computed(() => saving.value || !sameOffer(current.value, props.campaign.offer))

async function save() {
  const sent = current.value

  saving.value = true
  error.value = null
  saved.value = false

  try {
    const response = await campaignApi.updateOffer(props.campaign.id, sent)
    emit('update:campaign', response.data)
    saved.value = sameOffer(current.value, sent)
  } catch (e) {
    const apiError = toApiError(e)
    error.value = errorMessage(apiError.code, apiError.params)
  } finally {
    saving.value = false
  }
}

// "Pay" stays below "buy".
watch(buy, (value) => {
  if (pay.value >= value) {
    pay.value = value - 1
  }
})
watch([type, percent, buy, pay], () => {
  saved.value = false
})
watch(dirty, (value) => emit('dirty', value), { immediate: true })
</script>

<template>
  <div class="offer">
    <div class="offer__row">
      <span class="offer__title">
        {{ tr.contentStep.offer.inline }}
        <ElTooltip placement="bottom">
          <template #content>
            <p class="offer__hint">{{ tr.contentStep.offer.hint }}</p>
          </template>
          <ElIcon class="offer__info" tabindex="0" :aria-label="tr.contentStep.offer.hint">
            <InfoFilled />
          </ElIcon>
        </ElTooltip>
      </span>

      <ElSelect
        v-model="type"
        :aria-label="tr.contentStep.offer.label"
        :disabled="readonly || disabled"
        class="offer__select"
      >
        <ElOption
          v-for="option in OFFER_TYPES"
          :key="option"
          :value="option"
          :label="tr.offerTypes[option]"
        />
      </ElSelect>

      <span v-if="type === 'percent'" class="offer__numbers">
        <ElInputNumber
          v-model="percent"
          :min="1"
          :max="MAX_PERCENT"
          :precision="0"
          :aria-label="tr.contentStep.offer.percent"
          :disabled="readonly || disabled"
          controls-position="right"
          class="offer__number"
        />
        <span class="offer__unit">{{ tr.contentStep.offer.percentSuffix }}</span>
      </span>

      <span v-if="type === 'buy_x_pay_y'" class="offer__numbers">
        <ElInputNumber
          v-model="buy"
          :min="2"
          :max="MAX_BUY"
          :precision="0"
          :aria-label="tr.contentStep.offer.buy"
          :disabled="readonly || disabled"
          controls-position="right"
          class="offer__number"
        />
        <span class="offer__unit">{{ tr.contentStep.offer.buy.toLocaleLowerCase('tr') }}</span>
        <ElInputNumber
          v-model="pay"
          :min="1"
          :max="buy - 1"
          :precision="0"
          :aria-label="tr.contentStep.offer.pay"
          :disabled="readonly || disabled"
          controls-position="right"
          class="offer__number"
        />
        <span class="offer__unit">{{ tr.contentStep.offer.pay.toLocaleLowerCase('tr') }}</span>
      </span>

      <template v-if="!readonly">
        <ElButton :loading="saving" :disabled="disabled" class="offer__save" @click="save">
          {{ tr.contentStep.offer.save }}
        </ElButton>
        <span v-if="saved" class="offer__saved">{{ tr.contentStep.saved }}</span>
      </template>
    </div>

    <ElAlert
      v-if="error"
      :title="error"
      type="error"
      show-icon
      :closable="false"
      class="offer__alert"
    />
  </div>
</template>

<style scoped>
/* The same compact row as the link above it. */
.offer {
  padding: 8px 12px;
  margin-bottom: 12px;
  background: var(--el-bg-color);
  border: 1px solid var(--el-border-color-light);
  border-radius: var(--el-border-radius-base);
}

.offer__row {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 12px;
  align-items: center;
}

.offer__title {
  display: inline-flex;
  gap: 6px;
  align-items: center;
  font-weight: 600;
}

.offer__info {
  color: var(--el-text-color-secondary);
  cursor: help;
}

.offer__select {
  width: 220px;
}

.offer__numbers {
  display: inline-flex;
  gap: 8px;
  align-items: center;
}

.offer__number {
  width: 96px;
}

.offer__unit {
  color: var(--el-text-color-regular);
  white-space: nowrap;
}

.offer__hint {
  max-width: 280px;
  margin: 0;
}

.offer__alert {
  margin-top: 8px;
}

.offer__saved {
  font-size: 13px;
  color: var(--el-color-success);
}

@media (max-width: 767px) {
  .offer__row {
    align-items: stretch;
  }

  .offer__title {
    flex: 1 0 100%;
  }

  .offer__select,
  .offer__save {
    flex: 1 0 100%;
    width: 100%;
  }

  .offer__numbers {
    flex: 1 0 100%;
  }

  .offer__number {
    flex: 1 1 0;
    min-width: 0;
  }
}
</style>
