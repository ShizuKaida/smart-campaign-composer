<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessageBox } from 'element-plus'
import { ArrowRight } from '@element-plus/icons-vue'

import { campaignApi, segmentApi } from '@/api/endpoints'
import { toApiError, type ApiError } from '@/api/http'
import type { Audience, Campaign, RuleProblem, SegmentRule } from '@/api/types'
import { BRIEF_MAX, briefError } from '@/campaign/brief'
import CampaignSteps from '@/components/CampaignSteps.vue'
import DonutChart, { type DonutSegment } from '@/components/DonutChart.vue'
import StepActionBar from '@/components/StepActionBar.vue'
import RuleEditor from '@/components/segment/RuleEditor.vue'
import RuleView from '@/components/segment/RuleView.vue'
import { isLocked } from '@/campaign/steps'
import { errorMessage, formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'
import { emptyRule, problemsByNode } from '@/segment/tree'
import { useCatalogStore } from '@/stores/catalog'

const PREVIEW_DELAY_MS = 400

const props = defineProps<{ id: string }>()

const route = useRoute()
const router = useRouter()
const catalogStore = useCatalogStore()

const campaign = ref<Campaign | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
const generating = ref(false)
const generationError = ref<ApiError | null>(null)

const editing = ref(false)
const workingBrief = ref('')
const working = ref<SegmentRule | null>(null)
// Saving an unchanged rule would only mark it as edited by hand.
const changed = ref(false)
const preview = ref<Audience | null>(null)
const previewValid = ref(false)
const checking = ref(false)
const previewError = ref<string | null>(null)
const problems = ref<Map<string, RuleProblem[]>>(new Map())
const saving = ref(false)
const saveError = ref<string | null>(null)

let previewTimer: ReturnType<typeof setTimeout> | undefined
let previewRun = 0

const segment = computed(() => campaign.value?.segment ?? null)
// After approval the rule is shown without editing, saving or regenerating (D-84).
const locked = computed(() => campaign.value !== null && isLocked(campaign.value.status))
const audience = computed(() => (editing.value ? preview.value : (segment.value?.audience ?? null)))
const problemCount = computed(() => problems.value.size)
// A changed brief is saved by reading a new rule from it, so the brief and the rule always match (D-87).
const briefChanged = computed(
  () => editing.value && workingBrief.value.trim() !== (campaign.value?.brief ?? ''),
)
const workingBriefError = computed(() => (editing.value ? briefError(workingBrief.value) : null))
const canSave = computed(() => {
  if (saving.value || generating.value) {
    return false
  }

  return briefChanged.value
    ? workingBriefError.value === null
    : changed.value && previewValid.value && !checking.value
})
const generationErrors = computed(() => {
  const errors = generationError.value?.params.errors
  return Array.isArray(errors) ? (errors as RuleProblem[]) : []
})

async function load() {
  loading.value = true
  loadError.value = null

  try {
    const [loaded] = await Promise.all([campaignApi.get(props.id), catalogStore.load()])
    campaign.value = loaded.data
  } catch (e) {
    const apiError = toApiError(e)
    loadError.value = errorMessage(apiError.code, apiError.params)
    return
  } finally {
    loading.value = false
  }

  if (route.query.generate === '1' && campaign.value.segment === null && !locked.value) {
    // Drop the flag first, so a page refresh does not generate again.
    await router.replace({ name: 'campaign-audience', params: { id: props.id }, query: {} })
    await generate()
  }
}

/** Reads a rule from the stored brief, or from `brief` and then stores it too; true when a rule was stored. */
async function generate(brief?: string): Promise<boolean> {
  generating.value = true
  generationError.value = null

  try {
    campaign.value = (await campaignApi.generateSegment(props.id, brief)).data
    return true
  } catch (e) {
    generationError.value = toApiError(e)
    return false
  } finally {
    generating.value = false
  }
}

async function regenerate() {
  if (segment.value?.source === 'manual') {
    try {
      await ElMessageBox.confirm(tr.audienceStep.regenerateConfirm, tr.audienceStep.regenerate, {
        confirmButtonText: tr.common.confirm,
        cancelButtonText: tr.common.cancel,
        type: 'warning',
      })
    } catch {
      return
    }
  }

  await generate()
}

/** Opens the content step; it starts generating when a selected channel has no content yet. */
function toContent() {
  const missing = campaign.value?.channels.some((channel) => !campaign.value?.contents[channel])

  router.push({
    name: 'campaign-content',
    params: { id: props.id },
    query: missing ? { generate: '1' } : {},
  })
}

function startEditing(rule: SegmentRule) {
  generationError.value = null
  saveError.value = null

  if (!editing.value) {
    workingBrief.value = campaign.value?.brief ?? ''
  }

  working.value = rule
  changed.value = segment.value?.rule !== rule
  preview.value = segment.value?.rule === rule ? segment.value.audience : null
  previewValid.value = segment.value?.rule === rule
  problems.value = new Map()
  previewError.value = null
  editing.value = true

  if (!previewValid.value) {
    schedulePreview()
  }
}

function stopEditing() {
  clearTimeout(previewTimer)
  previewRun++
  checking.value = false
  editing.value = false
  working.value = null
}

function change(rule: SegmentRule) {
  working.value = rule
  changed.value = true
  previewValid.value = false
  schedulePreview()
}

function schedulePreview() {
  clearTimeout(previewTimer)
  // An answer still on its way belongs to an earlier rule; it must not mark this one valid.
  previewRun++
  checking.value = true
  previewTimer = setTimeout(runPreview, PREVIEW_DELAY_MS)
}

async function runPreview() {
  const rule = working.value
  const run = ++previewRun

  if (rule === null) {
    return
  }

  try {
    const response = await segmentApi.preview(rule)

    if (run === previewRun) {
      preview.value = response.data.audience
      problems.value = new Map()
      previewError.value = null
      previewValid.value = true
    }
  } catch (e) {
    if (run !== previewRun) {
      return
    }

    const apiError = toApiError(e)
    // The last counts belong to an earlier rule; showing them next to an invalid one would mislead.
    preview.value = null
    previewValid.value = false

    if (apiError.code === 'invalid_segment_rule') {
      problems.value = problemsByNode((apiError.params.errors as RuleProblem[] | undefined) ?? [])
      previewError.value = null
    } else {
      problems.value = new Map()
      previewError.value = errorMessage(apiError.code, apiError.params)
    }
  } finally {
    if (run === previewRun) {
      checking.value = false
    }
  }
}

async function save() {
  if (briefChanged.value) {
    await saveBrief()
    return
  }

  // Edits replace the rule with a new object, so a different one means it was changed while saving.
  const rule = working.value

  if (rule === null) {
    return
  }

  saving.value = true
  saveError.value = null

  try {
    campaign.value = (await campaignApi.updateSegment(props.id, rule)).data

    // A rule changed while saving stays open as an unsaved change against what was just saved.
    if (working.value === rule) {
      stopEditing()
    }
  } catch (e) {
    const apiError = toApiError(e)

    if (apiError.code === 'invalid_segment_rule' && working.value === rule) {
      problems.value = problemsByNode((apiError.params.errors as RuleProblem[] | undefined) ?? [])
      previewValid.value = false
    }

    saveError.value = errorMessage(apiError.code, apiError.params)
  } finally {
    saving.value = false
  }
}

/** Claude reads a new rule from the changed brief; the brief is stored only with it (D-87). */
async function saveBrief() {
  // The new rule replaces whatever was edited by hand, in this session or before.
  if (changed.value || segment.value?.source === 'manual') {
    try {
      await ElMessageBox.confirm(
        tr.audienceStep.briefRegenerateConfirm,
        tr.audienceStep.regenerate,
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

  saveError.value = null

  if (await generate(workingBrief.value.trim())) {
    stopEditing()
  }
}

function reachable(channel: 'sms' | 'email'): number {
  return audience.value?.[channel] ?? 0
}

function reachSegments(channel: 'sms' | 'email'): DonutSegment[] {
  const total = audience.value?.total ?? 0

  return [
    { key: 'reachable', value: reachable(channel), color: 'var(--el-color-primary)' },
    { key: 'other', value: total - reachable(channel), color: 'var(--el-fill-color-dark)' },
  ]
}

/** Whole-number share of the audience a channel reaches; a dash for an empty audience. */
function reachShare(channel: 'sms' | 'email'): string {
  const total = audience.value?.total ?? 0

  return total > 0 ? `%${Math.round((reachable(channel) / total) * 100)}` : '–'
}

function reachLabel(channel: 'sms' | 'email'): string {
  return formatText(tr.audienceStep.reachShare, {
    channel: tr.channels[channel],
    count: numberFormat.format(reachable(channel)),
    total: numberFormat.format(audience.value?.total ?? 0),
  })
}

const numberFormat = new Intl.NumberFormat('tr-TR')

watch(
  () => props.id,
  () => load(),
)
onMounted(load)
onBeforeUnmount(() => clearTimeout(previewTimer))
</script>

<template>
  <section>
    <CampaignSteps active="audience" :campaign-id="campaign?.id" :status="campaign?.status" />
    <h1 class="page-title">{{ tr.audienceStep.title }}</h1>

    <ElAlert v-if="loadError" :title="loadError" type="error" show-icon :closable="false">
      <ElButton @click="load">{{ tr.common.retry }}</ElButton>
    </ElAlert>

    <ElSkeleton v-else-if="loading" :rows="4" animated />

    <template v-else-if="campaign">
      <ElAlert
        v-if="locked"
        :title="tr.sendStep.lockedNotice"
        type="info"
        show-icon
        :closable="false"
        class="audience__alert"
      />

      <!-- Across the page, so the audience card on the right starts level with the rule card. -->
      <div v-if="!editing && (campaign.name || campaign.brief)" class="audience__brief">
        <strong v-if="campaign.name">{{ campaign.name }}</strong>
        <p>{{ campaign.brief }}</p>
      </div>

      <div class="layout-split">
        <div class="audience__main">
          <ElCard v-if="editing" class="audience__card" shadow="never">
            <template #header>
              <label for="audience-brief">{{ tr.audienceStep.briefLabel }}</label>
            </template>
            <strong v-if="campaign.name" class="audience__name">{{ campaign.name }}</strong>
            <ElInput
              id="audience-brief"
              v-model="workingBrief"
              type="textarea"
              :autosize="{ minRows: 3, maxRows: 10 }"
              :disabled="generating"
            />
            <div
              class="audience__counter"
              :class="{ 'audience__counter--over': workingBrief.length > BRIEF_MAX }"
            >
              {{ workingBrief.length }} / {{ BRIEF_MAX }}
            </div>
            <div v-if="briefChanged && workingBriefError" class="audience__error" role="alert">
              {{ workingBriefError }}
            </div>
            <ElAlert
              v-else-if="briefChanged"
              :title="tr.audienceStep.briefChanged"
              type="info"
              show-icon
              :closable="false"
            />
          </ElCard>

          <ElCard v-if="generating" class="audience__card" shadow="never">
            <div class="audience__generating" role="status" aria-live="polite">
              <span class="audience__spinner" aria-hidden="true" />
              <strong>{{ tr.audienceStep.generating }}</strong>
              <p>{{ tr.audienceStep.generatingHint }}</p>
            </div>
            <ElSkeleton :rows="3" animated class="audience__generating-skeleton" />
          </ElCard>

          <template v-else>
            <ElAlert
              v-if="generationError"
              :title="
                generationError.code === 'segment_generation_failed'
                  ? tr.audienceStep.generationFailed
                  : errorMessage(generationError.code, generationError.params)
              "
              type="error"
              show-icon
              :closable="false"
              class="audience__alert"
            >
              <template v-if="generationError.code === 'segment_generation_failed'">
                <p>{{ errorMessage(generationError.code, generationError.params) }}</p>
                <ul v-if="generationErrors.length > 0">
                  <li v-for="(problem, index) in generationErrors" :key="index">
                    {{ errorMessage(problem.code, problem.params) }}
                  </li>
                </ul>
              </template>
              <!-- While editing, saving again retries with the changed brief. -->
              <div v-if="!editing" class="audience__buttons">
                <ElButton v-if="generationError.code === 'llm_unavailable'" @click="generate()">
                  {{ tr.common.retry }}
                </ElButton>
                <ElButton
                  v-if="generationError.code === 'segment_generation_failed'"
                  @click="startEditing(emptyRule())"
                >
                  {{ tr.audienceStep.startEmpty }}
                </ElButton>
              </div>
            </ElAlert>

            <ElCard
              v-if="editing && working && catalogStore.catalog"
              class="audience__card"
              shadow="never"
            >
              <template #header>{{ tr.editor.title }}</template>
              <RuleEditor
                :rule="working"
                :catalog="catalogStore.catalog"
                :problems="problems"
                @update:rule="change"
              />
              <ElAlert
                v-if="problemCount > 0"
                :title="tr.editor.invalid"
                type="warning"
                show-icon
                :closable="false"
                class="audience__alert"
              />
              <ElAlert
                v-if="previewError || saveError"
                :title="(previewError ?? saveError) as string"
                type="error"
                show-icon
                :closable="false"
                class="audience__alert"
              />
            </ElCard>

            <ElCard v-else-if="segment" class="audience__card" shadow="never">
              <template #header>{{ tr.audienceStep.rule }}</template>
              <RuleView :group="segment.rule" />
            </ElCard>

            <!-- Wide column: the assumptions are sentences, the aside keeps only the numbers. -->
            <ElCard v-if="!editing && segment" shadow="never" class="audience__card">
              <template #header>{{ tr.audienceStep.assumptions }}</template>
              <ul v-if="segment.assumptions.length > 0" class="audience__assumptions">
                <li v-for="(assumption, index) in segment.assumptions" :key="index">
                  {{ assumption }}
                </li>
              </ul>
              <p v-else class="audience__muted">
                {{
                  segment.source === 'manual'
                    ? tr.audienceStep.manualAssumptions
                    : tr.audienceStep.noAssumptions
                }}
              </p>
            </ElCard>
          </template>
        </div>

        <aside
          v-if="!generating && (editing || segment)"
          class="layout-split__aside audience__aside"
        >
          <ElCard shadow="never" class="audience__card">
            <template #header>
              <div class="audience__header">
                <span>{{ editing ? tr.editor.liveCount : tr.audienceStep.audience }}</span>
                <span v-if="!editing && segment" class="audience__tags">
                  <ElTooltip
                    v-if="segment.generated_by === 'fake'"
                    :content="tr.audienceStep.fakeLlmHint"
                  >
                    <ElTag type="warning" size="small">{{ tr.audienceStep.fakeLlm }}</ElTag>
                  </ElTooltip>
                  <ElTag v-if="segment.source === 'manual'" type="info" size="small">
                    {{ tr.audienceStep.manual }}
                  </ElTag>
                </span>
              </div>
            </template>
            <p v-if="editing && checking" class="audience__muted">{{ tr.editor.checking }}</p>
            <p v-else-if="editing && !audience" class="audience__muted">
              {{ tr.editor.countUnavailable }}
            </p>
            <div v-else-if="audience" class="audience__counts">
              <div class="audience__count audience__count--total">
                <div class="audience__number">{{ numberFormat.format(audience.total) }}</div>
                <div class="audience__muted">{{ tr.audienceStep.total }}</div>
              </div>
              <!-- How much of the audience each channel reaches: those who allow it, out of the total. -->
              <div v-for="channel in campaign.channels" :key="channel" class="audience__count">
                <DonutChart
                  :segments="reachSegments(channel)"
                  :label="reachLabel(channel)"
                  :size="88"
                  :thickness="10"
                >
                  <strong class="audience__share">{{ reachShare(channel) }}</strong>
                </DonutChart>
                <div class="audience__number audience__number--channel">
                  {{ numberFormat.format(reachable(channel)) }}
                </div>
                <div class="audience__muted">
                  {{ formatText(tr.audienceStep.reachable, { channel: tr.channels[channel] }) }}
                </div>
              </div>
            </div>
          </ElCard>
        </aside>
      </div>

      <StepActionBar v-if="!generating && (editing || segment)">
        <template #actions>
          <template v-if="editing">
            <ElButton size="large" @click="stopEditing">{{ tr.common.cancel }}</ElButton>
            <ElButton
              type="primary"
              size="large"
              :disabled="!canSave"
              :loading="saving"
              @click="save"
            >
              {{ tr.common.save }}
            </ElButton>
          </template>
          <template v-else>
            <ElButton v-if="!locked" size="large" @click="regenerate">
              {{ tr.audienceStep.regenerate }}
            </ElButton>
            <ElButton v-if="!locked" size="large" @click="startEditing(segment!.rule)">
              {{ tr.audienceStep.edit }}
            </ElButton>
            <ElButton type="primary" size="large" @click="toContent">
              {{ tr.audienceStep.toContent }}
              <ElIcon class="el-icon--right"><ArrowRight /></ElIcon>
            </ElButton>
          </template>
        </template>
      </StepActionBar>
    </template>
  </section>
</template>

<style scoped>
.audience__brief {
  padding: 10px 14px;
  margin-bottom: 16px;
  color: var(--el-text-color-regular);
  background: var(--el-fill-color-light);
  border-radius: var(--el-border-radius-base);
}

.audience__brief p {
  margin: 4px 0 0;
  white-space: pre-wrap;
}

.audience__card,
.audience__alert {
  margin-bottom: 16px;
}

.audience__aside .audience__card:last-child {
  margin-bottom: 0;
}

.audience__name {
  display: block;
  margin-bottom: 8px;
}

.audience__counter {
  margin: 4px 0 8px;
  font-size: 12px;
  color: var(--el-text-color-secondary);
  text-align: right;
}

.audience__counter--over,
.audience__error {
  color: var(--el-color-danger);
}

.audience__error {
  font-size: 13px;
}

.audience__alert + .audience__alert {
  margin-top: 12px;
}

.audience__header {
  display: flex;
  gap: 8px;
  align-items: center;
  justify-content: space-between;
}

.audience__tags {
  display: flex;
  gap: 6px;
}

.audience__assumptions {
  padding-left: 20px;
  margin: 0;
  line-height: 1.6;
}

.audience__muted {
  margin: 0;
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

/* The total on its own row, the channels side by side under it. */
.audience__counts {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
  gap: 12px 16px;
}

.audience__count--total {
  grid-column: 1 / -1;
}

.audience__number {
  font-size: 36px;
  font-weight: 600;
  line-height: 1.1;
  color: var(--el-color-primary);
}

.audience__count:not(.audience__count--total) {
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
}

.audience__count:not(.audience__count--total) .audience__number {
  margin-top: 8px;
}

.audience__number--channel {
  font-size: 22px;
}

.audience__share {
  font-size: 18px;
  font-variant-numeric: tabular-nums;
}

.audience__buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  justify-content: flex-end;
}

@media (max-width: 767px) {
  .audience__number {
    font-size: 30px;
  }

  .audience__number--channel {
    font-size: 22px;
  }

  .audience__buttons .el-button {
    flex: 1;
  }
}

.audience__alert .audience__buttons {
  margin-top: 8px;
}

/* While Claude reads the brief: a turning ring in the accent colour, what is happening, and a faint outline of the rule. */
.audience__generating {
  display: flex;
  flex-direction: column;
  gap: 6px;
  align-items: center;
  padding: 24px 12px 16px;
  text-align: center;
}

.audience__generating strong {
  margin-top: 10px;
  font-size: 16px;
}

.audience__generating p {
  max-width: 420px;
  margin: 0;
  font-size: 14px;
  color: var(--el-text-color-secondary);
}

.audience__spinner {
  width: 48px;
  height: 48px;
  border: 4px solid var(--el-color-primary-light-8);
  border-top-color: var(--el-color-primary);
  border-radius: 50%;
  animation: audience-spin 0.9s linear infinite;
}

.audience__generating-skeleton {
  opacity: 0.6;
}

@keyframes audience-spin {
  to {
    transform: rotate(360deg);
  }
}

@media (prefers-reduced-motion: reduce) {
  .audience__spinner {
    animation-duration: 2.4s;
  }
}
</style>
