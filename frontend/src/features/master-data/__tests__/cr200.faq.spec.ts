/**
 * CR-200 (E): nav topik FAQ memakai panel gulir mandiri yang selalu muat di layar (usePanelMuatLayar) dan, saat dibuka
 * lewat deep link `/faq/:id`, item aktif digulir ke tampilan di dalam nav sesudah pohon + artikel dimuat.
 */
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

const perbarui = vi.fn()
const gulirKeAktif = vi.fn()
let panelRef: { value: HTMLElement | null } | null = null
vi.mock('@/shared/composables/usePanelMuatLayar', () => ({
  usePanelMuatLayar: (panel: { value: HTMLElement | null }) => {
    panelRef = panel
    return { perbarui, gulirKeAktif }
  },
}))
vi.mock('../services/faq.service', () => ({
  FAQ_SEARCH_MAX_LENGTH: 100,
  faqService: { tree: vi.fn(), search: vi.fn(), article: vi.fn(), rate: vi.fn() },
}))

import { faqService } from '../services/faq.service'
import type { FaqArticleDetail, FaqTopic } from '../types'
import FaqView from '../views/FaqView.vue'

const tree: FaqTopic[] = Array.from({ length: 5 }, (_, t) => ({
  id: String(t + 1),
  nama: `Topik ${t + 1}`,
  sub_topics: [{ id: `${t + 1}0`, nama: `Sub ${t + 1}`, articles: Array.from({ length: 8 }, (_, a) => ({ id: t === 3 && a === 7 ? '7' : `${t + 1}0${a}`, title: `Artikel ${t + 1}.${a + 1}` })) }],
}))
const detail: FaqArticleDetail = {
  id: '7',
  title: 'Artikel 4.8',
  content: '<p>Isi</p>',
  topic: { id: '4', nama: 'Topik 4' },
  sub_topic: { id: '40', nama: 'Sub 4' },
  updated_at: null,
  related: [],
  rating: { can_rate: false, rated: false, rate: null },
}

beforeEach(() => {
  setActivePinia(createPinia())
  perbarui.mockReset()
  gulirKeAktif.mockReset()
  vi.mocked(faqService.tree).mockReset().mockResolvedValue(tree)
  vi.mocked(faqService.article).mockReset().mockResolvedValue(detail)
})

describe('FaqView — nav topik panjang (CR-200 E)', () => {
  it('deep link /faq/7: topik artikel terbuka, item aktif ada di nav, lalu nav diperbarui dan item aktif digulir ke tampilan', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/faq/:id?', name: 'faq', component: FaqView },
        { path: '/master/:entity?', name: 'master-data', component: { render: () => null } },
      ],
    })
    await router.push('/faq/7')
    await router.isReady()
    const w = mount(FaqView, { global: { plugins: [router] }, attachTo: document.body })
    await flushPromises()

    const nav = w.get('[data-testid="faq-topic-nav"]')
    expect(panelRef?.value).toBe(nav.element)
    expect(nav.classes()).toContain('pane-scroll')
    expect(nav.get('[aria-current="page"]').attributes('data-testid')).toBe('faq-article-7')
    expect(perbarui).toHaveBeenCalled()
    expect(gulirKeAktif).toHaveBeenCalled()
    w.unmount()
  })

  it('R1 (P1): membuka / menutup topik tidak melompatkan nav ke artikel aktif (hanya tinggi panel diperbarui)', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/faq/:id?', name: 'faq', component: FaqView },
        { path: '/master/:entity?', name: 'master-data', component: { render: () => null } },
      ],
    })
    await router.push('/faq/7')
    await router.isReady()
    const w = mount(FaqView, { global: { plugins: [router] }, attachTo: document.body })
    await flushPromises()
    const gulirAwal = gulirKeAktif.mock.calls.length
    const perbaruiAwal = perbarui.mock.calls.length

    await w.get('[data-testid="faq-topic-2"]').trigger('click')
    await flushPromises()
    await w.get('[data-testid="faq-topic-2"]').trigger('click')
    await flushPromises()
    await w.get('[data-testid="faq-topic-4"]').trigger('click')
    await flushPromises()

    expect(gulirKeAktif.mock.calls.length).toBe(gulirAwal)
    expect(perbarui.mock.calls.length).toBeGreaterThan(perbaruiAwal)
    w.unmount()
  })
})
