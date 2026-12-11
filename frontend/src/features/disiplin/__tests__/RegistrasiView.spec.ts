/** MAKE-505 — Registrasi Temuan: wajib isi di klien, kolom pelapor sesuai jenis, galat 422 per kolom, AC-D04.5. */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/disiplin.service', async (asli) => {
  const mod = await asli<typeof import('../services/disiplin.service')>()
  return { ...mod, disiplinService: { saya: vi.fn(), referensi: vi.fn(), registrasi: vi.fn() } }
})

import { disiplinService } from '../services/disiplin.service'
import { resetDisiplin } from '../stores/disiplin'
import RegistrasiView from '../views/RegistrasiView.vue'

import { detailKasus, referensi, routerUji } from './fixture'
import { galatApi } from './galatApi'

const svc = vi.mocked(disiplinService)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

async function pasang() {
  svc.referensi.mockResolvedValue(referensi)
  svc.saya.mockResolvedValue({ peran: ['pic'], menu_petugas: true, menu_pegawai: true, menu_pengaturan: false, jumlah_tugas: 0 })
  const router = routerUji()
  await router.push('/disiplin/registrasi')
  const w = mount(RegistrasiView, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { w, router }
}

async function ketik(sel: string, nilai: string): Promise<void> {
  const el = q<HTMLInputElement | HTMLTextAreaElement>(sel)!
  el.value = nilai
  el.dispatchEvent(new Event('input'))
  await flushPromises()
}

beforeEach(() => {
  resetDisiplin()
  vi.clearAllMocks()
})
afterEach(() => {
  document.body.innerHTML = ''
  resetDisiplin()
})
enableAutoUnmount(afterEach)

describe('Registrasi Temuan', () => {
  it('wajib isi diperiksa di klien sebelum request', async () => {
    await pasang()
    q<HTMLButtonElement>('[data-testid="disiplin-reg-simpan"]')!.click()
    await flushPromises()
    expect(svc.registrasi).not.toHaveBeenCalled()
    const teks = q('[data-testid="disiplin-registrasi"]')!.textContent!
    expect(teks).toContain('Jenis sumber wajib dipilih.')
    expect(teks).toContain('NIP terlapor harus 18 digit.')
  })

  it('kolom pelapor mengikuti jenis: anonim tanpa NIP/nama, asal-usul bukti wajib', async () => {
    await pasang()
    expect(q('[data-testid="disiplin-reg-nip-pelapor"]')).not.toBeNull()
    const anonim = q<HTMLInputElement>('input[type="radio"][value="anonim"]')!
    anonim.checked = true
    anonim.dispatchEvent(new Event('change'))
    await flushPromises()
    expect(q('[data-testid="disiplin-reg-nip-pelapor"]')).toBeNull()
    expect(q('[data-testid="disiplin-reg-nama-pelapor"]')).toBeNull()
    q<HTMLButtonElement>('[data-testid="disiplin-reg-simpan"]')!.click()
    await flushPromises()
    expect(q('[data-testid="disiplin-registrasi"]')!.textContent).toContain('Asal-usul bukti wajib diisi untuk laporan anonim.')
  })

  it('AC-D04.5: tanggal & jenis sumber memakai komponen custom (tanpa input date / select native terlihat)', async () => {
    await pasang()
    expect(document.body.querySelectorAll('input[type="date"]')).toHaveLength(0)
    expect([...document.body.querySelectorAll('select')].every((e) => e.classList.contains('sr-only'))).toBe(true)
  })

  it('galat 422 per kolom dari server ditampilkan; sukses pindah ke detail', async () => {
    const { router } = await pasang()
    const native = q<HTMLSelectElement>('[data-testid="disiplin-reg-sumber"] select, select[aria-label="Jenis sumber"]')!
    native.value = '1'
    native.dispatchEvent(new Event('change'))
    await flushPromises()
    await ketik('[data-testid="disiplin-reg-tgl"] input', '01/12/2026')
    const tgl = q<HTMLInputElement>('[data-testid="disiplin-reg-tgl"] input')!
    tgl.dispatchEvent(new Event('blur'))
    await flushPromises()
    await ketik('[data-testid="disiplin-reg-nip-pelapor"] input, input[data-testid="disiplin-reg-nip-pelapor"]', '198001012010011001')
    await ketik('[data-testid="disiplin-reg-nip-terlapor"] input, input[data-testid="disiplin-reg-nip-terlapor"]', '199001012020011001')
    await ketik('[data-testid="disiplin-reg-uraian"]', 'Tidak masuk kerja')

    svc.registrasi.mockRejectedValueOnce(galatApi(422, { message: 'Isian tidak valid.', errors: { nip_terlapor: ['Terlapor harus pegawai aktif berjenis PNS atau PPPK.'] } }))
    q<HTMLButtonElement>('[data-testid="disiplin-reg-simpan"]')!.click()
    await flushPromises()
    expect(svc.registrasi).toHaveBeenCalledWith(expect.objectContaining({ sumber: 1, tgl_diterima: '2026-12-01', pelapor_jenis: 'pegawai' }))
    expect(q('[data-testid="disiplin-registrasi"]')!.textContent).toContain('Terlapor harus pegawai aktif berjenis PNS atau PPPK.')

    svc.registrasi.mockResolvedValueOnce(detailKasus({ kasus: { id: 9, tahap: 1 } }))
    q<HTMLButtonElement>('[data-testid="disiplin-reg-simpan"]')!.click()
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/disiplin/kasus/9')
  })
})
