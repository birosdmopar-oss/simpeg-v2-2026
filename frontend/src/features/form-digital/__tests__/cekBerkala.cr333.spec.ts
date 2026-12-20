/**
 * CR-333 — popup form digital/SKL dicek ulang tiap {@link INTERVAL_CEK_POPUP_MS} (15 menit, putusan Horii 20-12) selama sesi
 * login dan tab terlihat:
 * - 15 menit → satu request form + satu request SKL; tagihan BARU tampil, yang sudah tampil di sesi ini tidak muncul ulang;
 * - tab tersembunyi → tanpa request; terlihat lagi setelah jatuh tempo → langsung dicek;
 * - sesi berakhir (`clearSession`) / host dilepas → timer berhenti;
 * - kerangka dipasang ulang di sesi yang sama → jadwal sesi berlanjut (CR-310), tanpa muat sebelum jatuh tempo;
 * - urutan antrean tetap form digital → pengingat cuti → SKL.
 */
import { enableAutoUnmount, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/shared/layouts/nav.config', async (asli) => ({ ...(await asli<typeof import('@/shared/layouts/nav.config')>()), ACTIVE_PHASE: 7 }))
vi.mock('../services/formDigital.service', () => ({ formDigitalService: { saya: vi.fn(), isi: vi.fn() } }))
vi.mock('@/features/survei-layanan/services/surveiLayanan.service', () => ({ surveiLayananService: { saya: vi.fn(), kirim: vi.fn() } }))

import { Role } from '@/features/auth/types'
import { surveiLayananService } from '@/features/survei-layanan/services/surveiLayanan.service'
import type { TagihanSkl } from '@/features/survei-layanan/types'
import { resetAntreanDialog, useAntreanDialog } from '@/shared/composables/antreanDialog'
import { loginAs } from '@/shared/layouts/__tests__/shellTestUtils'
import { tungguKomponenMalas } from '@/test/komponenMalas'

import InteraksiPopupHost, { INTERVAL_CEK_POPUP_MS } from '../components/InteraksiPopupHost.vue'
import { formDigitalService } from '../services/formDigital.service'
import type { FormSaya } from '../types'

const svc = vi.mocked(formDigitalService)
const skl = vi.mocked(surveiLayananService)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

const form = (id: number): FormSaya => ({
  id,
  judul_form: `Form ${id}`,
  keterangan: null,
  tgl_mulai: '2026-12-01',
  tgl_akhir: '2026-12-31',
  form: { versi: 1, pertanyaan: [{ id: 'nama', tipe: 'teks', label: 'Nama', wajib: false }] },
})
const tagihan = (id: number): TagihanSkl => ({ jenis_rwy: 3, id_rwy: id, jenis_layanan: 'KARPEG', info: `Info layanan ${id}` })

const terlihatSebagai = (v: DocumentVisibilityState) => vi.spyOn(document, 'visibilityState', 'get').mockReturnValue(v)
const ubahTerlihat = () => document.dispatchEvent(new Event('visibilitychange'))
const pasang = () => mount(InteraksiPopupHost, { props: { fase: 7 }, attachTo: document.body })
const jumlah = () => ({ form: svc.saya.mock.calls.length, skl: skl.saya.mock.calls.length })

async function maju(ms: number): Promise<void> {
  await vi.advanceTimersByTimeAsync(ms)
  await tungguKomponenMalas()
}

async function simpanForm(): Promise<void> {
  q<HTMLButtonElement>('[data-testid="form-isian-simpan"]')!.click()
  await tungguKomponenMalas()
}

beforeEach(() => {
  vi.useFakeTimers()
  svc.saya.mockReset().mockResolvedValue([])
  svc.isi.mockReset().mockResolvedValue({ id: 1 })
  skl.saya.mockReset().mockResolvedValue([])
  skl.kirim.mockReset().mockResolvedValue({ status: 'tercatat' })
})
afterEach(() => {
  vi.restoreAllMocks()
  vi.useRealTimers()
  resetAntreanDialog()
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

describe('InteraksiPopupHost — cek berkala (CR-333)', () => {
  it('selang bernama 15 menit; tiap jatuh tempo tepat satu request form + satu request SKL; tagihan baru tampil', async () => {
    expect(INTERVAL_CEK_POPUP_MS).toBe(15 * 60_000)
    loginAs(Role.PEGAWAI)
    pasang()
    await tungguKomponenMalas()
    expect(jumlah()).toEqual({ form: 1, skl: 1 })

    svc.saya.mockResolvedValue([form(7)])
    await maju(INTERVAL_CEK_POPUP_MS - 1)
    expect(jumlah()).toEqual({ form: 1, skl: 1 })
    expect(q('[data-testid="form-isian-dialog"]')).toBeNull()

    await maju(1)
    expect(jumlah()).toEqual({ form: 2, skl: 2 })
    expect(q('[data-testid="form-isian-dialog"]')?.textContent).toContain('Form 7')

    await maju(INTERVAL_CEK_POPUP_MS)
    expect(jumlah()).toEqual({ form: 3, skl: 3 })
  })

  it('tagihan yang sudah tampil di sesi ini tidak muncul ulang; hanya yang baru', async () => {
    svc.saya.mockResolvedValue([form(1)])
    skl.saya.mockResolvedValue([tagihan(9)])
    loginAs(Role.PEGAWAI)
    pasang()
    await tungguKomponenMalas()
    expect(q('[data-testid="form-isian-dialog"]')?.textContent).toContain('Form 1')
    await simpanForm()
    expect(q('[data-testid="skl-dialog"]')?.textContent).toContain('Info layanan 9')

    // Belum diisi (mis. server belum mencatat) → tetap tidak tampil ulang; SKL yang sedang tampil tidak dobel.
    svc.saya.mockResolvedValue([form(1), form(2)])
    skl.saya.mockResolvedValue([tagihan(9)])
    await maju(INTERVAL_CEK_POPUP_MS)
    expect(document.body.querySelectorAll('[data-testid="skl-dialog"]')).toHaveLength(1)
    expect(q('[data-testid="skl-dialog"]')?.textContent).not.toContain('dari')
    expect(q('[data-testid="form-isian-dialog"]')).toBeNull()

    // SKL dituntaskan → form baru (2) mendapat giliran; form 1 tidak kembali.
    q<HTMLButtonElement>('[data-testid="skl-rate-5"]')!.click()
    const kritik = q<HTMLTextAreaElement>('[data-testid="skl-dialog"] textarea')!
    kritik.value = 'Baik'
    kritik.dispatchEvent(new Event('input'))
    q<HTMLButtonElement>('[data-testid="skl-simpan"]')!.click()
    await tungguKomponenMalas()
    expect(q('[data-testid="skl-dialog"]')).toBeNull()
    expect(q('[data-testid="form-isian-dialog"]')?.textContent).toContain('Form 2')
    await simpanForm()
    expect(q('[data-testid="form-isian-dialog"]')).toBeNull()

    await maju(INTERVAL_CEK_POPUP_MS)
    expect(q('[data-testid="form-isian-dialog"]')).toBeNull()
    expect(q('[data-testid="skl-dialog"]')).toBeNull()
    expect(svc.isi.mock.calls.map((c) => c[0])).toEqual([1, 2])
  })

  it('tab tersembunyi → tanpa request walau lewat jatuh tempo; terlihat lagi → langsung dicek sekali', async () => {
    loginAs(Role.PEGAWAI)
    pasang()
    await tungguKomponenMalas()
    terlihatSebagai('hidden')
    ubahTerlihat()
    await maju(3 * INTERVAL_CEK_POPUP_MS)
    expect(jumlah()).toEqual({ form: 1, skl: 1 })

    terlihatSebagai('visible')
    ubahTerlihat()
    await tungguKomponenMalas()
    expect(jumlah()).toEqual({ form: 2, skl: 2 })

    // Terlihat lagi sebelum jatuh tempo → tanpa request, jadwal sisa waktunya.
    terlihatSebagai('hidden')
    ubahTerlihat()
    await maju(5 * 60_000)
    terlihatSebagai('visible')
    ubahTerlihat()
    await tungguKomponenMalas()
    expect(jumlah()).toEqual({ form: 2, skl: 2 })
    await maju(10 * 60_000)
    expect(jumlah()).toEqual({ form: 3, skl: 3 })
  })

  it('sesi berakhir (clearSession) → timer berhenti; host dilepas → timer berhenti', async () => {
    const auth = loginAs(Role.PEGAWAI)
    pasang()
    await tungguKomponenMalas()
    auth.clearSession()
    await maju(3 * INTERVAL_CEK_POPUP_MS)
    expect(jumlah()).toEqual({ form: 1, skl: 1 })
    expect(vi.getTimerCount()).toBe(0)

    loginAs(Role.PEGAWAI)
    const w = pasang()
    await tungguKomponenMalas()
    expect(jumlah()).toEqual({ form: 2, skl: 2 })
    w.unmount()
    await maju(3 * INTERVAL_CEK_POPUP_MS)
    expect(jumlah()).toEqual({ form: 2, skl: 2 })
  })

  it('kerangka dipasang ulang di sesi yang sama: tanpa muat sebelum jatuh tempo, lalu ikut jadwal sesi', async () => {
    loginAs(Role.PEGAWAI)
    pasang().unmount()
    await tungguKomponenMalas()
    await maju(10 * 60_000)
    pasang()
    await tungguKomponenMalas()
    expect(jumlah()).toEqual({ form: 1, skl: 1 })
    await maju(5 * 60_000)
    expect(jumlah()).toEqual({ form: 2, skl: 2 })
  })

  it('urutan antrean tetap: form digital → pengingat cuti → SKL untuk tagihan baru hasil cek berkala', async () => {
    loginAs(Role.PEGAWAI)
    pasang()
    await tungguKomponenMalas()

    svc.saya.mockResolvedValue([form(3)])
    skl.saya.mockResolvedValue([tagihan(4)])
    await maju(INTERVAL_CEK_POPUP_MS - 1_000)
    // Pengingat cuti sedang memuat (di bawah BATAS_MEMUAT_MS) saat cek berkala jatuh tempo.
    const pengingat = useAntreanDialog().daftar('pengingat-cuti')
    await maju(1_000)
    expect(q('[data-testid="form-isian-dialog"]')?.textContent).toContain('Form 3')
    expect(q('[data-testid="skl-dialog"]')).toBeNull()

    await simpanForm()
    // Pengingat masih memuat → SKL menunggu.
    expect(q('[data-testid="skl-dialog"]')).toBeNull()
    const tutupPengingat = await pengingat.minta()
    await tungguKomponenMalas()
    expect(q('[data-testid="skl-dialog"]')).toBeNull()
    tutupPengingat()
    await tungguKomponenMalas()
    expect(q('[data-testid="skl-dialog"]')?.textContent).toContain('Info layanan 4')
  })

  it('role tanpa popup (Super Admin) → tanpa request dan tanpa timer', async () => {
    loginAs(Role.SUPER_ADMIN)
    pasang()
    await maju(2 * INTERVAL_CEK_POPUP_MS)
    expect(jumlah()).toEqual({ form: 0, skl: 0 })
  })
})
