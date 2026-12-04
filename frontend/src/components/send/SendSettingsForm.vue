<script setup lang="ts">
import { computed } from 'vue'

import type { SendMode, SendSettings } from '@/api/types'
import { fromTurkeyIso, isPastTurkeyDay, toTurkeyIso } from '@/send/time'
import { tr } from '@/locale/tr'

const props = defineProps<{
  modelValue: SendSettings
  /** Backend field errors by field name (`mode`, `starts_at`, `quiet_start`, `quiet_end`). */
  errors?: Record<string, string>
  disabled?: boolean
}>()
const emit = defineEmits<{ 'update:modelValue': [settings: SendSettings] }>()

/** The picker works with the Turkey wall-clock time as `YYYY-MM-DDTHH:mm:00`; the offset is added on the way out. */
const startsAt = computed(() => fromTurkeyIso(props.modelValue.starts_at))
/**
 * Equal start and end means no quiet hours; without both the defaults apply. The tag next to the title says which.
 */
const quietActive = computed(
  () =>
    props.modelValue.quiet_start === undefined ||
    props.modelValue.quiet_end === undefined ||
    props.modelValue.quiet_start !== props.modelValue.quiet_end,
)

function withoutStart(): SendSettings {
  const copy = { ...props.modelValue }
  delete copy.starts_at

  return copy
}

function setMode(mode: SendMode) {
  emit('update:modelValue', { ...withoutStart(), mode })
}

function setStartsAt(value: string | null) {
  emit(
    'update:modelValue',
    value ? { ...withoutStart(), starts_at: toTurkeyIso(value) } : withoutStart(),
  )
}

function setQuiet(field: 'quiet_start' | 'quiet_end', value: string | null) {
  if (value) {
    emit('update:modelValue', { ...props.modelValue, [field]: value })
  }
}

const isPastDay = (day: Date) => isPastTurkeyDay(day, new Date())
</script>

<template>
  <ElForm label-position="top" class="settings" @submit.prevent>
    <ElFormItem :label="tr.sendStep.settingsTitle" :error="errors?.mode">
      <ElRadioGroup
        :model-value="modelValue.mode"
        :disabled="disabled"
        class="settings__modes"
        @update:model-value="
          (value: string | number | boolean | undefined) => setMode(value as SendMode)
        "
      >
        <ElRadio v-for="(label, mode) in tr.sendStep.modes" :key="mode" :value="mode">
          {{ label }}
        </ElRadio>
      </ElRadioGroup>
    </ElFormItem>

    <ElFormItem
      v-if="modelValue.mode === 'scheduled'"
      :label="tr.sendStep.startsAt"
      :error="errors?.starts_at"
    >
      <ElDatePicker
        :model-value="startsAt"
        type="datetime"
        value-format="YYYY-MM-DDTHH:mm:00"
        format="DD.MM.YYYY HH:mm"
        :placeholder="tr.sendStep.startsAtPlaceholder"
        :aria-label="tr.sendStep.startsAt"
        :disabled-date="isPastDay"
        :disabled="disabled"
        :clearable="false"
        class="settings__picker"
        @update:model-value="setStartsAt"
      />
    </ElFormItem>

    <div class="settings__quiet">
      <div class="settings__quiet-title">
        <span>{{ tr.sendStep.quietHours }}</span>
        <ElTag size="small" :type="quietActive ? 'primary' : 'info'">
          {{ quietActive ? tr.sendStep.quietOn : tr.sendStep.quietOff }}
        </ElTag>
      </div>
      <p class="settings__hint settings__hint--top">
        {{ tr.sendStep.quietHoursHint }} {{ tr.sendStep.noQuietHours }}
      </p>
      <div class="field-row">
        <ElFormItem :label="tr.sendStep.quietStart" :error="errors?.quiet_start" class="field">
          <ElTimeSelect
            :model-value="modelValue.quiet_start"
            start="00:00"
            end="23:30"
            step="00:30"
            :clearable="false"
            :aria-label="tr.sendStep.quietStart"
            :disabled="disabled"
            class="field__control"
            @update:model-value="(value: string | null) => setQuiet('quiet_start', value)"
          />
        </ElFormItem>
        <ElFormItem :label="tr.sendStep.quietEnd" :error="errors?.quiet_end" class="field">
          <ElTimeSelect
            :model-value="modelValue.quiet_end"
            start="00:00"
            end="23:30"
            step="00:30"
            :clearable="false"
            :aria-label="tr.sendStep.quietEnd"
            :disabled="disabled"
            class="field__control"
            @update:model-value="(value: string | null) => setQuiet('quiet_end', value)"
          />
        </ElFormItem>
      </div>
    </div>
  </ElForm>
</template>

<style scoped>
.settings__modes {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 16px;
}

.settings__picker {
  width: 100%;
  max-width: 280px;
}

.settings__quiet-title {
  display: flex;
  gap: 8px;
  align-items: center;
  margin-bottom: 4px;
  font-size: 14px;
  color: var(--el-text-color-regular);
}

.settings__hint.settings__hint--top {
  margin-bottom: 10px;
}

/* Start and end side by side, also in the narrow side column. */
.settings__quiet .field-row {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0 12px;
}

.settings__quiet .field {
  min-width: 0;
}

.settings__hint {
  margin: 0;
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

@media (max-width: 767px) {
  .settings__picker {
    max-width: none;
  }

  .settings__modes {
    flex-direction: column;
    align-items: flex-start;
  }
}
</style>
