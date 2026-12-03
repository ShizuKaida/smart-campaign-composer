<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { ElMessageBox } from 'element-plus'
import { Check } from '@element-plus/icons-vue'

import { contentApi } from '@/api/endpoints'
import { toApiError } from '@/api/http'
import type {
  Campaign,
  Catalog,
  Channel,
  ContentPreview,
  EmailFields,
  EmailMessage,
  RuleProblem,
  SmsFields,
  SmsMessage,
} from '@/api/types'
import { useContentGeneration } from '@/content/generation'
import { problemsByField, sameFields, toEmailFields, toSmsFields } from '@/content/fields'
import { errorMessage, formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'

import EmailFieldsEditor from './EmailFieldsEditor.vue'
import PhoneBubble from './PhoneBubble.vue'
import SmsFieldsEditor from './SmsFieldsEditor.vue'

const PREVIEW_DELAY_MS = 400

const props = defineProps<{
  campaign: Campaign
  channel: Channel
  catalog: Catalog
  /** Changes when the link target was saved, so the check runs again (link lengths change SMS lengths). */
  linkVersion: number
  /** Generate right away when the channel has no content yet ("İçeriğe geç"). */
  autoStart: boolean
  /** Approved campaign: show the content and its check, but never generate, regenerate or save (D-84). */
  readonly?: boolean
  /** Inside a tab that already names the channel: no card frame and no channel name header. */
  embedded?: boolean
}>()
const emit = defineEmits<{
  'update:campaign': [campaign: Campaign]
  dirty: [dirty: boolean]
  /** True while Claude writes and until the written text is shown in the editor. */
  writing: [writing: boolean]
}>()

const generation = useContentGeneration()
const saved = computed(() => props.campaign.contents[props.channel])
// The working copy is only ever replaced, never changed in place.
const working = ref<SmsFields | EmailFields | null>(saved.value?.fields ?? null)
const dirty = computed(
  () =>
    working.value !== null &&
    (saved.value === undefined || !sameFields(working.value, saved.value.fields)),
)

const preview = ref<ContentPreview<SmsMessage | EmailMessage> | null>(null)
const checking = ref(false)
const checkValid = ref(false)
const checkProblems = ref<RuleProblem[]>([])
const checkError = ref<string | null>(null)
const saving = ref(false)
const saveError = ref<string | null>(null)
// After Claude finished, the written text stays on screen until its first check is back, so the editor and its preview
// appear together instead of one after the other.
const revealing = ref(false)
const writing = computed(() => generation.state.running || revealing.value)
const busy = computed(() => saving.value || writing.value)
// A pending request can still replace the saved text, even if the editor currently matches it.
const pendingChanges = computed(() => dirty.value || busy.value)

let timer: ReturnType<typeof setTimeout> | undefined
let checkRun = 0

const problems = computed(() => problemsByField(checkProblems.value))
const canSave = computed(
  () => dirty.value && checkValid.value && !checking.value && !busy.value && !props.readonly,
)
const channelName = computed(() => tr.channels[props.channel])
// While revealing, the stream is over and the stored fields are what Claude wrote.
const streamed = computed(() => (revealing.value ? working.value : generation.state.partial))
const streamedSms = computed(() => toSmsFields(streamed.value))
const streamedEmail = computed(() => toEmailFields(streamed.value))
// The preview's message shape depends on the channel, which the template cannot express.
const smsPreview = computed(() => preview.value as ContentPreview<SmsMessage> | null)
const emailPreview = computed(() => preview.value as ContentPreview<EmailMessage> | null)
const generationError = computed(() => generation.state.error)

function schedule(delay = PREVIEW_DELAY_MS) {
  clearTimeout(timer)
  // An answer still on its way belongs to earlier fields; it must not mark these valid.
  checkRun++

  if (working.value === null) {
    checking.value = false
    revealing.value = false
    return
  }

  checking.value = true
  checkValid.value = false
  timer = setTimeout(check, delay)
}

async function check() {
  const fields = working.value
  const run = ++checkRun

  if (fields === null) {
    return
  }

  try {
    const response = await contentApi.preview(props.campaign.id, props.channel, fields)

    if (run === checkRun) {
      preview.value = response.data
      checkProblems.value = response.data.problems
      checkValid.value = response.data.problems.length === 0
      checkError.value = null
    }
  } catch (e) {
    if (run !== checkRun) {
      return
    }

    const apiError = toApiError(e)
    checkValid.value = false

    if (apiError.code === 'invalid_content') {
      preview.value = null
      checkProblems.value = (apiError.params.errors as RuleProblem[] | undefined) ?? []
      checkError.value = null
    } else {
      checkError.value = errorMessage(apiError.code, apiError.params)
    }
  } finally {
    if (run === checkRun) {
      checking.value = false
      revealing.value = false
    }
  }
}

/**
 * Takes a campaign the server returned (after generating or saving) as the new saved state. Text typed while the
 * request ran is kept: it stays an unsaved change against what was just saved.
 */
function adopt(campaign: Campaign, keepEdits = false) {
  emit('update:campaign', campaign)
  saveError.value = null
  generation.reset()

  if (!keepEdits) {
    working.value = campaign.contents[props.channel]?.fields ?? working.value
    checkProblems.value = []
  }
}

async function run() {
  if (busy.value || props.readonly) {
    return
  }

  const campaign = await generation.start(props.campaign.id, props.channel)

  if (campaign !== null) {
    revealing.value = true
    adopt(campaign)
    // After the watcher on the new fields, so the first check runs at once instead of after the typing pause.
    await nextTick()
    schedule(0)
    return
  }

  const error = generation.state.error

  if (error?.code === 'content_generation_failed') {
    // Claude's last answer becomes an unsaved working copy, with the problems the backend found (D-40).
    const partial = generation.state.partial
    working.value = props.channel === 'sms' ? toSmsFields(partial) : toEmailFields(partial)
    checkProblems.value = Array.isArray(error.params.errors)
      ? (error.params.errors as RuleProblem[])
      : []
  }
}

async function regenerate() {
  if (busy.value || props.readonly) {
    return
  }

  if (dirty.value || saved.value?.source === 'manual') {
    try {
      await ElMessageBox.confirm(
        formatText(tr.contentStep.regenerateConfirm, { channel: channelName.value }),
        tr.contentStep.regenerate,
        {
          confirmButtonText: tr.common.confirm,
          cancelButtonText: tr.common.cancel,
          type: 'warning',
        },
      )
    } catch {
      return
    }
  }

  await run()
}

async function save() {
  // The working copy is only replaced, never changed in place, so a new object means it was edited meanwhile.
  const fields = working.value

  if (fields === null || !canSave.value) {
    return
  }

  saving.value = true
  saveError.value = null

  try {
    const campaign = (await contentApi.update(props.campaign.id, props.channel, fields)).data
    adopt(campaign, working.value !== fields)
  } catch (e) {
    const apiError = toApiError(e)

    // Problems of the saved fields only describe what is on screen when nothing was typed meanwhile.
    if (apiError.code === 'invalid_content' && working.value === fields) {
      checkProblems.value = (apiError.params.errors as RuleProblem[] | undefined) ?? []
      checkValid.value = false
    }

    saveError.value = errorMessage(apiError.code, apiError.params)
  } finally {
    saving.value = false
  }
}

function discard() {
  if (busy.value) {
    return
  }

  working.value = saved.value?.fields ?? null
  checkProblems.value = []
  saveError.value = null
  generation.reset()
}

watch(working, () => schedule())
watch(
  () => props.linkVersion,
  () => schedule(0),
)
watch(pendingChanges, (value) => emit('dirty', value), { immediate: true })
watch(writing, (value) => emit('writing', value), { immediate: true })

onMounted(() => {
  if (props.autoStart && saved.value === undefined && !props.readonly) {
    void run()
  } else {
    schedule(0)
  }
})
onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <ElCard class="channel" :class="{ 'channel--embedded': embedded }" shadow="never">
    <template v-if="!embedded" #header>
      <div class="channel__header">
        <span>{{ channelName }}</span>
        <span class="channel__tags">
          <ElTooltip v-if="saved?.generated_by === 'fake'" :content="tr.contentStep.fakeLlmHint">
            <ElTag type="warning" size="small">{{ tr.audienceStep.fakeLlm }}</ElTag>
          </ElTooltip>
          <ElTag v-if="saved?.source === 'manual'" type="info" size="small">
            {{ tr.audienceStep.manual }}
          </ElTag>
        </span>
      </div>
    </template>

    <div
      v-if="embedded && (saved?.generated_by === 'fake' || saved?.source === 'manual')"
      class="channel__tags channel__tags--embedded"
    >
      <ElTooltip v-if="saved?.generated_by === 'fake'" :content="tr.contentStep.fakeLlmHint">
        <ElTag type="warning" size="small">{{ tr.audienceStep.fakeLlm }}</ElTag>
      </ElTooltip>
      <ElTag v-if="saved?.source === 'manual'" type="info" size="small">
        {{ tr.audienceStep.manual }}
      </ElTag>
    </div>

    <div v-if="writing" class="channel__stream">
      <ElSkeleton v-if="!revealing && generation.state.text === ''" :rows="3" animated />
      <PhoneBubble v-else-if="channel === 'sms'" :text="streamedSms.text" />
      <dl v-else class="channel__fields">
        <template v-for="key in ['subject', 'preheader', 'headline'] as const" :key="key">
          <template v-if="streamedEmail[key]">
            <dt>{{ tr.contentStep.fields[key] }}</dt>
            <dd>{{ streamedEmail[key] }}</dd>
          </template>
        </template>
        <template v-for="(paragraph, index) in streamedEmail.paragraphs" :key="index">
          <dt>{{ formatText(tr.contentStep.fields.paragraph!, { index: index + 1 }) }}</dt>
          <dd>{{ paragraph }}</dd>
        </template>
        <template v-if="streamedEmail.button_text">
          <dt>{{ tr.contentStep.fields.button_text }}</dt>
          <dd>{{ streamedEmail.button_text }}</dd>
        </template>
      </dl>
      <p class="channel__muted">
        {{
          revealing
            ? tr.contentStep.checking
            : generation.state.attempt === 2
              ? tr.contentStep.repairing
              : tr.contentStep.generating
        }}
      </p>
    </div>

    <template v-else>
      <ElAlert
        v-if="generationError"
        :title="
          generationError.code === 'content_generation_failed'
            ? tr.contentStep.generationFailed
            : errorMessage(generationError.code, generationError.params)
        "
        type="error"
        show-icon
        :closable="false"
        class="channel__alert"
      >
        <template v-if="generationError.code === 'content_generation_failed'">
          <p>{{ errorMessage(generationError.code, generationError.params) }}</p>
          <p>{{ tr.contentStep.failedAnswerLoaded }}</p>
        </template>
        <div v-else class="channel__buttons">
          <ElButton @click="run">{{ tr.common.retry }}</ElButton>
        </div>
      </ElAlert>

      <!-- Kept for the marketer to decide on; regenerating or saving an edit clears it (D-87). -->
      <ElAlert
        v-if="saved?.brief_changed && !readonly"
        :title="tr.contentStep.briefChanged"
        type="warning"
        show-icon
        :closable="false"
        class="channel__alert"
      />

      <template v-if="working">
        <SmsFieldsEditor
          v-if="channel === 'sms'"
          :fields="working as SmsFields"
          :variables="catalog.variables.sms"
          :problems="problems"
          :preview="smsPreview"
          :all-problems="checkProblems"
          :checking="checking"
          :readonly="readonly"
          @update:fields="(fields) => (working = fields)"
        />
        <EmailFieldsEditor
          v-else
          :fields="working as EmailFields"
          :variables="catalog.variables.email"
          :problems="problems"
          :preview="emailPreview"
          :all-problems="checkProblems"
          :checking="checking"
          :readonly="readonly"
          @update:fields="(fields) => (working = fields)"
        />

        <ElAlert
          v-if="checkError || saveError"
          :title="(checkError ?? saveError) as string"
          type="error"
          show-icon
          :closable="false"
          class="channel__alert"
        />

        <div v-if="!readonly" class="channel__actions">
          <span v-if="dirty" class="channel__muted">{{ tr.contentStep.unsavedChanges }}</span>
          <span
            v-else-if="saved && !busy && !generationError && !saveError"
            role="status"
            class="channel__muted"
          >
            {{ tr.contentStep.saved }}
          </span>
          <div class="channel__buttons">
            <ElButton :disabled="busy" @click="regenerate">{{
              tr.contentStep.regenerate
            }}</ElButton>
            <ElButton v-if="dirty" :disabled="busy" @click="discard">{{
              tr.common.cancel
            }}</ElButton>
            <ElButton
              type="primary"
              size="large"
              :icon="Check"
              :disabled="!canSave"
              :loading="saving"
              @click="save"
            >
              {{ tr.common.save }}
            </ElButton>
          </div>
        </div>
      </template>

      <div v-else class="channel__empty">
        <p class="channel__muted">{{ tr.contentStep.noContent }}</p>
        <ElButton v-if="!readonly" type="primary" @click="run">{{
          tr.contentStep.generate
        }}</ElButton>
      </div>
    </template>
  </ElCard>
</template>

<style scoped>
.channel {
  margin-bottom: 16px;
}

.channel__header {
  display: flex;
  gap: 8px;
  align-items: center;
  justify-content: space-between;
}

.channel__tags {
  display: flex;
  gap: 6px;
}

/* Inside a tab the tab is the card: no second frame or shadow. */
.el-card.channel--embedded {
  margin-bottom: 0;
  background: transparent;
  border: 0;
  box-shadow: none;
}

.channel--embedded :deep(.el-card__body) {
  padding: 0;
}

.channel__tags--embedded {
  margin-bottom: 10px;
}

.channel__muted {
  margin: 0;
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

.channel__alert {
  margin-bottom: 12px;
}

.channel__fields {
  margin: 0 0 8px;
}

.channel__fields dt {
  font-size: 12px;
  color: var(--el-text-color-secondary);
}

.channel__fields dd {
  margin: 0 0 8px;
  overflow-wrap: anywhere;
}

.channel__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 16px;
  align-items: center;
  justify-content: flex-end;
  margin-top: 16px;
}

.channel__buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  justify-content: flex-end;
}

.channel__empty {
  display: flex;
  flex-direction: column;
  gap: 12px;
  align-items: flex-start;
}

@media (max-width: 767px) {
  .channel__actions,
  .channel__buttons {
    width: 100%;
  }

  .channel__buttons .el-button {
    flex: 1;
  }
}
</style>
