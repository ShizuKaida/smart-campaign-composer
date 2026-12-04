<script setup lang="ts">
import { computed, ref } from 'vue'
import { Delete } from '@element-plus/icons-vue'

import type { ContentPreview, EmailFields, EmailMessage, RuleProblem } from '@/api/types'
import { MAX_PARAGRAPHS } from '@/content/fields'
import { errorMessage, formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'

import ContentCheckResult from './ContentCheckResult.vue'
import EmailPreview from './EmailPreview.vue'
import LimitCounter from './LimitCounter.vue'
import PlaceholderChips from './PlaceholderChips.vue'
import PlaceholderInput from './PlaceholderInput.vue'

type Input = InstanceType<typeof PlaceholderInput>

const props = defineProps<{
  fields: EmailFields
  variables: string[]
  /** Problems by field path, from problemsByField(). */
  problems: Map<string, RuleProblem[]>
  preview: ContentPreview<EmailMessage> | null
  /** Every problem of the last check, for the summary. */
  allProblems: RuleProblem[]
  checking: boolean
  /** An approved campaign's content is shown without editing (D-84). */
  readonly?: boolean
  /** Claude is writing (or its text is being checked): the fields are read-only and the preview side shows `status`. */
  writing?: boolean
  status?: string
}>()
const emit = defineEmits<{ 'update:fields': [fields: EmailFields] }>()

// On a phone the form and the preview are two tabs; on a desktop they sit side by side.
const tab = ref<'edit' | 'preview'>('edit')
const inputs = new Map<string, Input>()
const lastFocused = ref('subject')

function register(key: string, element: unknown) {
  if (element) {
    inputs.set(key, element as Input)
  } else {
    inputs.delete(key)
  }
}

function insert(variable: string) {
  const target = inputs.get(lastFocused.value) ?? inputs.get('subject')
  target?.insert(variable)
}

function update(changes: Partial<EmailFields>) {
  emit('update:fields', { ...props.fields, ...changes })
}

function setParagraph(index: number, value: string) {
  update({ paragraphs: props.fields.paragraphs.map((p, i) => (i === index ? value : p)) })
}

function removeParagraph(index: number) {
  update({ paragraphs: props.fields.paragraphs.filter((_, i) => i !== index) })
}

const locked = computed(() => props.readonly || props.writing)
const problemsOf = (path: string) => props.problems.get(path)
</script>

<template>
  <div class="email">
    <ElRadioGroup v-model="tab" class="email__tabs" :disabled="writing">
      <ElRadioButton value="edit">{{ tr.contentStep.edit }}</ElRadioButton>
      <ElRadioButton value="preview">{{ tr.contentStep.preview }}</ElRadioButton>
    </ElRadioGroup>

    <div class="email__panes">
      <div class="email__form" :class="{ 'email__pane--hidden': tab !== 'edit' && !writing }">
        <p v-if="writing" role="status" class="email__status email__status--phone">{{ status }}</p>
        <PlaceholderChips
          v-if="!readonly"
          :disabled="writing"
          :variables="variables"
          @insert="insert"
        />

        <PlaceholderInput
          :ref="(el) => register('subject', el)"
          :model-value="fields.subject"
          :shimmer="writing && fields.subject === ''"
          :label="tr.contentStep.fields.subject!"
          :problems="problemsOf('subject')"
          :readonly="locked"
          @update:model-value="(value: string) => update({ subject: value })"
          @focus="lastFocused = 'subject'"
        />
        <LimitCounter :limit="preview?.limits.subject" />

        <PlaceholderInput
          :ref="(el) => register('preheader', el)"
          :model-value="fields.preheader"
          :shimmer="writing && fields.preheader === ''"
          :label="tr.contentStep.fields.preheader!"
          :problems="problemsOf('preheader')"
          :readonly="locked"
          @update:model-value="(value: string) => update({ preheader: value })"
          @focus="lastFocused = 'preheader'"
        />
        <PlaceholderInput
          :ref="(el) => register('headline', el)"
          :model-value="fields.headline"
          :shimmer="writing && fields.headline === ''"
          :label="tr.contentStep.fields.headline!"
          :problems="problemsOf('headline')"
          :readonly="locked"
          @update:model-value="(value: string) => update({ headline: value })"
          @focus="lastFocused = 'headline'"
        />

        <div v-for="(paragraph, index) in fields.paragraphs" :key="index" class="email__paragraph">
          <PlaceholderInput
            :ref="(el) => register(`p${index}`, el)"
            textarea
            :autosize="{ minRows: 2, maxRows: 8 }"
            :model-value="paragraph"
            :shimmer="writing && paragraph === ''"
            :label="formatText(tr.contentStep.fields.paragraph!, { index: index + 1 })"
            :problems="problemsOf(`paragraphs[${index}]`)"
            :readonly="locked"
            @update:model-value="(value: string) => setParagraph(index, value)"
            @focus="lastFocused = `p${index}`"
          >
            <template v-if="!readonly && fields.paragraphs.length > 1" #actions>
              <ElTooltip :content="tr.contentStep.removeParagraph">
                <ElButton
                  text
                  type="danger"
                  size="small"
                  :icon="Delete"
                  :aria-label="tr.contentStep.removeParagraph"
                  :disabled="writing"
                  @click="removeParagraph(index)"
                />
              </ElTooltip>
            </template>
          </PlaceholderInput>
        </div>
        <ul v-if="problemsOf('paragraphs')?.length" class="email__problems">
          <li v-for="(problem, index) in problemsOf('paragraphs')" :key="index">
            {{ errorMessage(problem.code, problem.params) }}
          </li>
        </ul>
        <ElButton
          v-if="!readonly && fields.paragraphs.length < MAX_PARAGRAPHS"
          :disabled="writing"
          @click="update({ paragraphs: [...fields.paragraphs, ''] })"
        >
          {{ tr.contentStep.addParagraph }}
        </ElButton>

        <PlaceholderInput
          :ref="(el) => register('button_text', el)"
          :model-value="fields.button_text"
          :shimmer="writing && fields.button_text === ''"
          :label="tr.contentStep.fields.button_text!"
          :problems="problemsOf('button_text')"
          :readonly="locked"
          @update:model-value="(value: string) => update({ button_text: value })"
          @focus="lastFocused = 'button_text'"
        />
      </div>

      <div
        class="email__preview"
        :class="{
          'email__pane--hidden': tab !== 'preview' || writing,
          'email__preview--writing': writing,
        }"
      >
        <p v-if="writing" role="status" class="email__status">{{ status }}</p>
        <div v-else class="email__fade">
          <EmailPreview v-if="preview?.message" :html="preview.message.html" />
          <ContentCheckResult :preview="preview" :problems="allProblems" :checking="checking" />
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.email__tabs {
  display: none;
  margin-bottom: 12px;
}

.email__panes {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  gap: 20px;
  align-items: start;
}

.email__form,
.email__preview {
  display: flex;
  flex-direction: column;
  gap: 10px;
  min-width: 0;
}

/* The preview side keeps its room while Claude writes, so the page does not jump when the preview fades in. */
.email__preview--writing {
  min-height: 160px;
}

.email__status {
  margin: 0;
  font-size: 13px;
  color: var(--el-text-color-secondary);
}

/* On a phone the preview pane is a tab that stays hidden while writing, so the status sits above the fields. */
.email__status--phone {
  display: none;
}

.email__fade {
  display: flex;
  flex-direction: column;
  gap: 10px;
  animation: email-fade-in 180ms ease-out;
}

@keyframes email-fade-in {
  from {
    opacity: 0;
  }

  to {
    opacity: 1;
  }
}

@media (prefers-reduced-motion: reduce) {
  .email__fade {
    animation: none;
  }
}

.email__paragraph {
  min-width: 0;
}

.email__problems {
  padding: 0;
  margin: 0;
  font-size: 13px;
  color: var(--el-color-danger);
  list-style: none;
}

@media (max-width: 767px) {
  .email__status--phone {
    display: block;
  }

  .email__tabs {
    display: inline-flex;
  }

  .email__panes {
    grid-template-columns: minmax(0, 1fr);
  }

  .email__pane--hidden {
    display: none;
  }
}
</style>
