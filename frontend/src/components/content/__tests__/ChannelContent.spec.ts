import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import ElementPlus from 'element-plus'

import type { ServerEvent } from '@/api/http'
import type {
  Campaign,
  Channel,
  ContentPreview,
  EmailFields,
  SmsFields,
  SmsMessage,
} from '@/api/types'
import { catalog, makeCampaign, simpleRule } from '@/components/segment/__tests__/fixtures'

import ChannelContent from '../ChannelContent.vue'
import EmailFieldsEditor from '../EmailFieldsEditor.vue'
import SmsFieldsEditor from '../SmsFieldsEditor.vue'

type Fields = SmsFields | EmailFields

const mocks = vi.hoisted(() => ({
  preview:
    vi.fn<
      (
        id: string,
        channel: Channel,
        fields: Fields,
      ) => Promise<{ data: ContentPreview<SmsMessage> }>
    >(),
  update: vi.fn<(id: string, channel: Channel, fields: Fields) => Promise<{ data: Campaign }>>(),
  generate:
    vi.fn<(id: string, channel: Channel, onEvent: (event: ServerEvent) => void) => Promise<void>>(),
}))

vi.mock('@/api/endpoints', () => ({
  contentApi: { preview: mocks.preview, update: mocks.update, generate: mocks.generate },
}))

function campaignWith(text: string, briefChanged = false): Campaign {
  return {
    ...makeCampaign({
      rule: simpleRule,
      source: 'llm',
      assumptions: [],
      generated_by: 'fake',
      audience: { total: 3, sms: 3, email: 3 },
    }),
    status: 'content_ready',
    contents: {
      sms: {
        fields: { text },
        source: 'manual',
        generated_by: null,
        template_version: 'sms-v1',
        updated_at: '2026-11-30T12:00:00Z',
        brief_changed: briefChanged,
      },
    },
  }
}

const validPreview = {
  data: { recipients: 3, problems: [], limits: {}, sample: null, message: { text: 'x' } },
} as {
  data: ContentPreview<SmsMessage>
}

function pending<T>() {
  let resolve!: (value: T) => void
  const promise = new Promise<T>((done) => {
    resolve = done
  })

  return { promise, resolve }
}

const wrappers: VueWrapper[] = []

async function mountGenerating(channel: Channel): Promise<VueWrapper> {
  const wrapper = mount(ChannelContent, {
    props: {
      campaign: { ...campaignWith('x'), contents: {} },
      channel,
      catalog,
      linkVersion: 0,
      autoStart: true,
    },
    global: { plugins: [ElementPlus] },
  })
  wrappers.push(wrapper)
  await vi.advanceTimersByTimeAsync(0)

  return wrapper
}

async function mountContent(briefChanged = false): Promise<VueWrapper> {
  const wrapper = mount(ChannelContent, {
    props: {
      campaign: campaignWith('Kayıtlı metin', briefChanged),
      channel: 'sms' as const,
      catalog,
      linkVersion: 0,
      autoStart: false,
      // The parent passes the saved campaign back down.
      'onUpdate:campaign': (campaign: Campaign) => wrapper.setProps({ campaign }),
    },
    global: { plugins: [ElementPlus] },
  })
  wrappers.push(wrapper)
  await vi.advanceTimersByTimeAsync(0)

  return wrapper
}

const saveButton = (wrapper: VueWrapper) =>
  wrapper.findAll('button').find((button) => button.text() === 'Kaydet')!

describe('ChannelContent', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    mocks.preview.mockReset()
    mocks.update.mockReset()
    mocks.generate.mockReset()
  })

  afterEach(() => {
    wrappers.splice(0).forEach((wrapper) => wrapper.unmount())
    vi.useRealTimers()
  })

  it('does not let an answer for earlier fields enable saving', async () => {
    const answer = pending<{ data: ContentPreview<SmsMessage> }>()
    mocks.preview.mockReturnValue(answer.promise)
    const wrapper = await mountContent()
    expect(mocks.preview).toHaveBeenCalledOnce()

    wrapper.findComponent(SmsFieldsEditor).vm.$emit('update:fields', { text: 'X'.repeat(200) })
    answer.resolve(validPreview)
    await flushPromises()

    expect(saveButton(wrapper).attributes('disabled')).toBeDefined()
  })

  it('keeps text typed while a save is running', async () => {
    mocks.preview.mockResolvedValue(validPreview)
    const saved = pending<{ data: Campaign }>()
    mocks.update.mockReturnValue(saved.promise)
    const wrapper = await mountContent()

    wrapper.findComponent(SmsFieldsEditor).vm.$emit('update:fields', { text: 'İlk düzenleme' })
    await vi.advanceTimersByTimeAsync(400)
    await flushPromises()
    await saveButton(wrapper).trigger('click')
    expect(mocks.update).toHaveBeenCalledWith('c1', 'sms', { text: 'İlk düzenleme' })

    wrapper
      .findComponent(SmsFieldsEditor)
      .vm.$emit('update:fields', { text: 'Kaydederken yazılan' })
    saved.resolve({ data: campaignWith('İlk düzenleme') })
    await flushPromises()

    expect(wrapper.findComponent(SmsFieldsEditor).props('fields')).toEqual({
      text: 'Kaydederken yazılan',
    })
    const dirty = wrapper.emitted('dirty') ?? []
    expect(dirty[dirty.length - 1]).toEqual([true])
  })

  it('warns about text written before the brief changed until it is saved again', async () => {
    mocks.preview.mockResolvedValue(validPreview)
    mocks.update.mockResolvedValue({ data: campaignWith('Yeni brief için metin') })
    const wrapper = await mountContent(true)
    await flushPromises()

    expect(wrapper.text()).toContain('Brief bu metin yazıldıktan sonra değişti.')

    wrapper
      .findComponent(SmsFieldsEditor)
      .vm.$emit('update:fields', { text: 'Yeni brief için metin' })
    await vi.advanceTimersByTimeAsync(400)
    await flushPromises()
    await saveButton(wrapper).trigger('click')
    await flushPromises()

    expect(wrapper.text()).not.toContain('Brief bu metin yazıldıktan sonra değişti.')
  })

  it('fills the read-only sms field with the streamed text and shows the status instead of the preview', async () => {
    const held = pending<void>()
    mocks.generate.mockImplementation(async (_id, _channel, onEvent) => {
      onEvent({ event: 'attempt', data: { attempt: 1 } })
      onEvent({ event: 'delta', data: { text: '{"text":"Merhaba {{first' } })
      await held.promise
    })
    const wrapper = await mountGenerating('sms')

    const field = wrapper.find('textarea')
    expect((field.element as HTMLTextAreaElement).value).toBe('Merhaba {{first')
    expect(field.attributes('readonly')).toBeDefined()
    expect(wrapper.find('.bubble').exists()).toBe(false)
    expect(wrapper.find('[role="status"]').text()).toBe('Claude metni yazıyor…')
    expect(wrapper.findComponent(SmsFieldsEditor).props('writing')).toBe(true)
    expect(wrapper.emitted('writing')?.slice(-1)[0]).toEqual([true])
    expect(saveButton(wrapper).attributes('disabled')).toBeDefined()

    held.resolve()
  })

  it('shows the email editor fields read-only while Claude writes', async () => {
    const held = pending<void>()
    mocks.generate.mockImplementation(async (_id, _channel, onEvent) => {
      onEvent({ event: 'attempt', data: { attempt: 1 } })
      onEvent({
        event: 'delta',
        data: { text: '{"subject":"Merhaba","headline":"Yeni","paragraphs":["İlk paragraf"' },
      })
      await held.promise
    })
    const wrapper = await mountGenerating('email')

    const editor = wrapper.findComponent(EmailFieldsEditor)
    expect(editor.props('writing')).toBe(true)
    const inputs = wrapper.findAll('input[type="text"], textarea')
    const values = inputs.map((input) => (input.element as HTMLInputElement).value)
    expect(values).toContain('Merhaba')
    expect(values).toContain('İlk paragraf')
    expect(inputs.length).toBeGreaterThanOrEqual(5)
    expect(inputs.every((input) => input.attributes('readonly') !== undefined)).toBe(true)
    expect(wrapper.find('iframe').exists()).toBe(false)
    expect(wrapper.text()).toContain('Claude metni yazıyor…')

    held.resolve()
  })
})
