/**
 * UiBreadcrumb — CR-196 (K12) + CR-201 (keputusan Horii 01-12): link memakai `text-brand-primary` (#2D3F9A, kontras di atas bercak biru latar), dengan pemisah
 * "/" (pseudo-elemen ber-alt kosong `.breadcrumb-pemisah`, tidak ikut teks ruas dan tidak dibacakan); ruas terakhir teks biasa berwarna teks V5 dengan aria-current="page".
 */
import { mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { describe, expect, it } from 'vitest'

import { UiBreadcrumb } from '..'

async function mountCrumb(items: Array<{ label: string; to?: string }>) {
  const stub = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: stub },
      { path: '/laporan', name: 'laporan', component: stub },
    ],
  })
  await router.push('/')
  await router.isReady()
  return mount(UiBreadcrumb, { props: { items }, global: { plugins: [router] } })
}

describe('UiBreadcrumb — V5 (K12)', () => {
  it('CR-201 (keputusan Horii 01-12): semua link memakai text-brand-primary (#2D3F9A), pressed brand-primary-pressed; hover underline; ring fokus biru', async () => {
    const w = await mountCrumb([{ label: 'Home', to: '/' }, { label: 'Laporan', to: '/laporan' }, { label: 'Unit Kerja' }])
    const links = w.findAll('a')

    expect(links.map((l) => l.text())).toEqual(['Home', 'Laporan'])
    for (const link of links) {
      expect(link.classes(), link.text()).toContain('text-brand-primary')
      expect(link.classes(), link.text()).toContain('active:text-brand-primary-pressed')
      expect(link.classes(), link.text()).not.toContain('text-brand-link')
      expect(link.classes(), link.text()).toContain('hover:underline')
      expect(link.classes(), link.text()).toContain('focus-visible:ring-brand-tertiary')
    }
    expect(links[0]?.find('svg').exists()).toBe(true)
  })

  it('pemisah "/" di antara ruas (pseudo-elemen; teks ruas tetap bersih)', async () => {
    const w = await mountCrumb([{ label: 'Beranda', to: '/' }, { label: 'Laporan', to: '/laporan' }, { label: 'Unit Kerja' }])
    const li = w.findAll('li')
    expect(li.map((x) => x.attributes('data-sep'))).toEqual([undefined, '/', '/'])
    expect(li[1]!.classes()).toContain('breadcrumb-pemisah')
    expect(li.map((x) => x.text())).toEqual(['Beranda', 'Laporan', 'Unit Kerja'])
  })

  it('ruas terakhir = teks biasa (bukan link) dengan aria-current="page" dan warna teks V5', async () => {
    const w = await mountCrumb([{ label: 'Home', to: '/' }, { label: 'Usulan Karpeg/Karis' }])
    const last = w.get('li:last-child span[aria-current="page"]')

    expect(last.element.tagName).toBe('SPAN')
    expect(last.text()).toBe('Usulan Karpeg/Karis')
    expect(last.classes()).toContain('text-v5-text')
    expect(last.classes()).not.toContain('text-brand-primary')
    expect(w.findAll('a')).toHaveLength(1)
    expect(w.get('nav').attributes('aria-label')).toBe('Jejak halaman')
  })
})
