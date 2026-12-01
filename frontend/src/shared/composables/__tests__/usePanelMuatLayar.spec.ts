/**
 * CR-200 (E): panel `.pane-scroll` (nav topik FAQ) selalu muat di layar — tinggi maksimum dari posisi atas panel yang
 * sebenarnya — dan item aktif digulir ke tampilan di dalam panel saja.
 */
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

import { enableAutoUnmount, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, ref } from 'vue'

import { usePanelMuatLayar } from '../usePanelMuatLayar'

enableAutoUnmount(afterEach)
afterEach(() => vi.restoreAllMocks())

function rect(top: number, height: number): DOMRect {
  return { top, bottom: top + height, height, left: 0, right: 300, width: 300, x: 0, y: top, toJSON: () => ({}) } as DOMRect
}

function pasang(opsi: { sticky?: boolean; atas?: number; aktifAtas?: number; scrollH?: number; clientH?: number } = {}) {
  let api!: ReturnType<typeof usePanelMuatLayar>
  const Uji = defineComponent({
    setup() {
      const panel = ref<HTMLElement | null>(null)
      api = usePanelMuatLayar(panel)
      return () => h('nav', { ref: panel, style: opsi.sticky === false ? {} : { position: 'sticky', top: '96px' } }, [h('a', { 'aria-current': 'page' }, 'Aktif')])
    },
  })
  const w = mount(Uji, { attachTo: document.body })
  const nav = w.element as HTMLElement
  vi.spyOn(nav, 'getBoundingClientRect').mockReturnValue(rect(opsi.atas ?? 308, 500))
  vi.spyOn(w.get('a').element, 'getBoundingClientRect').mockReturnValue(rect(opsi.aktifAtas ?? 400, 40))
  Object.defineProperty(nav, 'scrollHeight', { configurable: true, value: opsi.scrollH ?? 1800 })
  Object.defineProperty(nav, 'clientHeight', { configurable: true, value: opsi.clientH ?? 500 })
  return { w, nav, api }
}

describe('usePanelMuatLayar (CR-200 E)', () => {
  it('tinggi maksimum = tinggi layar − posisi atas panel sebenarnya − jarak shell (bukan rumus sticky-top)', () => {
    vi.spyOn(window, 'innerHeight', 'get').mockReturnValue(900)
    const { nav, api } = pasang({ atas: 308 })
    api.perbarui()
    expect(nav.style.getPropertyValue('--pane-max-h')).toBe(`${900 - 308 - 16}px`)
  })

  it('sesudah halaman digulir (panel menempel), atas = sticky-top → panel memanjang', () => {
    vi.spyOn(window, 'innerHeight', 'get').mockReturnValue(900)
    const { nav, api } = pasang({ atas: 40 })
    api.perbarui()
    expect(nav.style.getPropertyValue('--pane-max-h')).toBe(`${900 - 96 - 16}px`)
  })

  it('panel tidak sticky (< lg, halaman menggulir normal) → var tidak dipasang', () => {
    const { nav, api } = pasang({ sticky: false })
    api.perbarui()
    expect(nav.style.getPropertyValue('--pane-max-h')).toBe('')
  })

  it('item aktif di bawah area panel → panel (bukan halaman) digulir seperlunya', () => {
    const { nav, api } = pasang({ atas: 308, aktifAtas: 1500 })
    const gulirHalaman = vi.spyOn(window, 'scrollTo').mockImplementation(() => {})
    api.gulirKeAktif()
    expect(nav.scrollTop).toBe(1500 + 40 - (308 + 500) + 12)
    expect(gulirHalaman).not.toHaveBeenCalled()
  })

  it('item aktif sudah terlihat, atau panel tidak bisa digulir → tidak menggulir', () => {
    const a = pasang({ atas: 308, aktifAtas: 400 })
    a.api.gulirKeAktif()
    expect(a.nav.scrollTop).toBe(0)
    a.w.unmount()
    const b = pasang({ atas: 308, aktifAtas: 1500, scrollH: 500, clientH: 500 })
    b.api.gulirKeAktif()
    expect(b.nav.scrollTop).toBe(0)
  })

  it('main.css: .pane-scroll memakai --pane-max-h dengan rumus lama sebagai fallback', () => {
    const css = readFileSync(resolve(__dirname, '../../../assets/main.css'), 'utf-8')
    expect(css).toContain('max-height: var(--pane-max-h, calc(100vh - var(--sticky-top) - var(--shell-gap)));')
  })
})
