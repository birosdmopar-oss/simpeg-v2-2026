/**
 * MAKE-505 — Tugas Saya & Daftar Kasus: kolom Aksi = tombol ikon "Buka" (AC-D04.4), filter & saringan cepat dikirim ke API,
 * tanpa select native terlihat (AC-D04.5), Registrasi Temuan hanya untuk PIC.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/disiplin.service', async (asli) => {
  const mod = await asli<typeof import('../services/disiplin.service')>()
  return { ...mod, disiplinService: { saya: vi.fn(), tugas: vi.fn(), daftar: vi.fn() } }
})

import { disiplinService } from '../services/disiplin.service'
import { muatSaya, resetDisiplin } from '../stores/disiplin'
import DaftarKasusView from '../views/DaftarKasusView.vue'
import TugasSayaView from '../views/TugasSayaView.vue'

import { itemKasus, routerUji, STUB_KERANGKA } from './fixture'

const svc = vi.mocked(disiplinService)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

async function pasang(komponen: typeof DaftarKasusView | typeof TugasSayaView, peran: ('pic' | 'keuangan')[] = ['pic']) {
  svc.saya.mockResolvedValue({ peran, menu_petugas: true, menu_pegawai: true, menu_pengaturan: false, jumlah_tugas: 0 })
  await muatSaya()
  const router = routerUji()
  await router.push('/disiplin/kasus')
  const w = mount(komponen, { global: { plugins: [router], stubs: STUB_KERANGKA }, attachTo: document.body })
  await flushPromises()
  return { w, router }
}

beforeEach(() => {
  resetDisiplin()
  vi.clearAllMocks()
  svc.daftar.mockResolvedValue({ items: [itemKasus(5, { lewat_hari: 3, sisa_hari_kerja: null })], total: 1, page: 1, per_page: 20 })
  svc.tugas.mockResolvedValue({ kpi: { perlu_ditindak: 4, lewat_tenggat: 1, mendekati_tenggat: 3, koreksi_data: 2 }, items: [itemKasus(5)], total: 1, page: 1, per_page: 20 })
})
afterEach(() => {
  document.body.innerHTML = ''
  resetDisiplin()
})
enableAutoUnmount(afterEach)

describe('AC-D04.4 kolom Aksi daftar kasus', () => {
  it('tombol ikon "Buka" ber-aria-label "Buka <nomor>" dan testid disiplin-buka-<id>; klik membuka detail', async () => {
    const { router } = await pasang(DaftarKasusView)
    const btn = q<HTMLButtonElement>('[data-testid="disiplin-buka-5"]')!
    expect(btn.getAttribute('aria-label')).toBe('Buka DT-2026-0005')
    expect(btn.getAttribute('data-ui')).toBe('icon-button')
    expect(btn.getAttribute('data-tooltip')).toBe('Buka DT-2026-0005')
    expect(q('[data-testid="disiplin-baris-5"]')!.textContent).toContain('20 Des 2026 · Lewat 3 HK')
    btn.click()
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/disiplin/kasus/5')
  })

  it('Tugas Saya: KPI + tombol Buka yang sama', async () => {
    await pasang(TugasSayaView)
    expect(svc.tugas).toHaveBeenCalledWith(1, 20)
    const kpi = q('[data-testid="disiplin-kpi"]')!.textContent!
    expect(kpi).toContain('Perlu dilengkapi')
    expect(kpi).toContain('4')
    expect(kpi).toContain('Permohonan koreksi data')
    // CR-268 (AC-D04.8): kartu "Mendekati tenggat (≤ 2 HK)" di antara "Perlu dilengkapi" dan "Lewat tenggat" (urutan v31).
    const kartu = [...document.body.querySelectorAll('[data-testid^="disiplin-kpi-"]')].map((el) => el.getAttribute('data-testid'))
    expect(kartu).toEqual(['disiplin-kpi-perlu', 'disiplin-kpi-mendekati', 'disiplin-kpi-lewat', 'disiplin-kpi-koreksi'])
    const mendekati = q('[data-testid="disiplin-kpi-mendekati"]')!.textContent!
    expect(mendekati).toContain('Mendekati tenggat (≤ 2 HK)')
    expect(mendekati).toContain('3')
    expect(q('[data-testid="disiplin-kpi-lewat"]')!.textContent).toContain('1')
    expect(q('[data-testid="disiplin-buka-5"]')!.getAttribute('aria-label')).toBe('Buka DT-2026-0005')
    // CR-262: tenggat = tanggal + sisa hari kerja.
    expect(q('[data-testid="disiplin-baris-5"]')!.textContent).toContain('20 Des 2026 · sisa 5 HK')
  })
})

describe('Daftar Kasus — saringan', () => {
  it('saringan cepat & tahap dikirim ke API dari halaman 1 (CR-262: bawaan "Kasus aktif")', async () => {
    await pasang(DaftarKasusView)
    expect(svc.daftar).toHaveBeenLastCalledWith({ q: '', tahap: null, saring: 'aktif', page: 1, per_page: 20 })
    expect(document.body.querySelector<HTMLInputElement>('input[type="radio"][value="aktif"]')!.checked).toBe(true)
    const lewat = document.body.querySelector<HTMLInputElement>('input[type="radio"][value="lewat"]')!
    lewat.checked = true
    lewat.dispatchEvent(new Event('change'))
    await flushPromises()
    expect(svc.daftar).toHaveBeenLastCalledWith(expect.objectContaining({ saring: 'lewat', page: 1 }))
  })

  it('AC-D04.5: tanpa select native terlihat', async () => {
    await pasang(DaftarKasusView)
    const select = [...document.body.querySelectorAll('select')]
    expect(select.every((e) => e.classList.contains('sr-only'))).toBe(true)
  })

  it('Registrasi Temuan hanya untuk PIC', async () => {
    const { w } = await pasang(DaftarKasusView)
    expect(q('[data-testid="disiplin-kasus-registrasi"]')).not.toBeNull()
    w.unmount()
    resetDisiplin()
    await pasang(DaftarKasusView, ['keuangan'])
    expect(q('[data-testid="disiplin-kasus-registrasi"]')).toBeNull()
  })
})
