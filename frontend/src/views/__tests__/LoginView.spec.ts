import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import ElementPlus from 'element-plus'
import { createMemoryHistory, createRouter } from 'vue-router'

import { ApiError } from '@/api/http'
import type { User } from '@/api/types'

const mocks = vi.hoisted(() => ({
  login: vi.fn<(email: string, password: string) => Promise<{ data: User }>>(),
}))

vi.mock('@/api/endpoints', () => ({ authApi: { login: mocks.login } }))

import LoginView from '../LoginView.vue'

const blank = { render: () => null }
const demoUser = { data: { id: 1, name: 'Demo', email: 'marketer@example.com' } }

async function submitLogin(path: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/login', name: 'login', component: LoginView },
      { path: '/campaigns', name: 'campaigns', component: blank },
      { path: '/campaigns/new', name: 'campaign-new', component: blank },
    ],
  })
  await router.push(path)
  const wrapper = mount(LoginView, { global: { plugins: [ElementPlus, router] } })
  const inputs = wrapper.findAll('input')
  await inputs[0]!.setValue('marketer@example.com')
  await inputs[1]!.setValue('password')
  await wrapper.find('form').trigger('submit')
  await flushPromises()

  return { router, wrapper }
}

describe('LoginView', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    mocks.login.mockReset()
  })

  it('goes to the campaign list after login', async () => {
    mocks.login.mockResolvedValue(demoUser)

    const { router } = await submitLogin('/login')

    expect(mocks.login).toHaveBeenCalledWith('marketer@example.com', 'password')
    expect(router.currentRoute.value.name).toBe('campaigns')
  })

  it('goes back to the page the user came from', async () => {
    mocks.login.mockResolvedValue(demoUser)

    const { router } = await submitLogin('/login?redirect=/campaigns/new')

    expect(router.currentRoute.value.name).toBe('campaign-new')
  })

  it('shows the Turkish message for wrong credentials', async () => {
    mocks.login.mockRejectedValue(new ApiError(401, 'invalid_credentials'))

    const { router, wrapper } = await submitLogin('/login')

    expect(wrapper.text()).toContain('Email ya da parola hatalı.')
    expect(router.currentRoute.value.name).toBe('login')
  })

  it('marks empty fields under the field and sends nothing', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/login', name: 'login', component: LoginView }],
    })
    await router.push('/login')
    const wrapper = mount(LoginView, { global: { plugins: [ElementPlus, router] } })

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(mocks.login).not.toHaveBeenCalled()
    const errors = wrapper.findAll('.login__field-error').map((item) => item.text())
    expect(errors).toEqual(['Email adresinizi girin.', 'Parolanızı girin.'])
    expect(wrapper.find('.el-alert').exists()).toBe(false)
  })

  it('shows a field the server rejected under that field', async () => {
    mocks.login.mockRejectedValue(
      new ApiError(422, 'validation_failed', {}, { email: ['The email must be valid.'] }),
    )

    const { wrapper } = await submitLogin('/login')

    expect(wrapper.find('.login__field-error').text()).toBe('Geçerli bir email adresi girin.')
    expect(wrapper.find('.el-alert').exists()).toBe(false)
  })
})
