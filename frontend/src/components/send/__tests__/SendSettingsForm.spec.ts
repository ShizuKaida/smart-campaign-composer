import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import ElementPlus from 'element-plus'

import type { SendSettings } from '@/api/types'
import SendSettingsForm from '../SendSettingsForm.vue'

function mountForm(settings: SendSettings) {
  return mount(SendSettingsForm, {
    props: { modelValue: settings },
    global: { plugins: [ElementPlus] },
  })
}

describe('SendSettingsForm', () => {
  it('says under the quiet hours title whether they apply and what they do', () => {
    const on = mountForm({ mode: 'immediate', quiet_start: '22:00', quiet_end: '09:00' })
    const off = mountForm({ mode: 'immediate', quiet_start: '00:00', quiet_end: '00:00' })

    expect(on.find('.settings__quiet-title').text()).toContain('Açık')
    expect(off.find('.settings__quiet-title').text()).toContain('Kapalı')
    // The explanation comes right after the title, before the time fields.
    expect(on.find('.settings__quiet-title + .settings__hint').text()).toContain(
      'Bu saatler arasında mesaj gönderilmez',
    )
  })
})
