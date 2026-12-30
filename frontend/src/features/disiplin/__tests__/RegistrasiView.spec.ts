/**
 * MAKE-505 — Registrasi Temuan: wajib isi di klien, kolom pelapor sesuai jenis, galat 422 per kolom, AC-D04.5.
 * CR-260 (K-35): terlapor & pelapor pegawai dipilih lewat pencarian nama/NIP (min. 3 huruf, jabatan · unit, kartu + Ganti).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/disiplin.service', async (asli) => {
  const mod = await asli<typeof import('../services/disiplin.service')>()
  return { ...mod, disiplinService: { saya: vi.fn(), referensi: vi.fn(), registrasi: vi.fn(), cariPegawai: vi.fn(), kartuTerlapor: vi.fn() } }
})

import { UiCombobox } from '@/shared/ui'

import { LABEL_TIDAK_AKTIF, PESAN_TERLAPOR_TIDAK_AKTIF } from '../constants'
import { disiplinService } from '../services/disiplin.service'
import { resetDisiplin } from '../stores/disiplin'
import RegistrasiView from '../views/RegistrasiView.vue'

import { detailKasus, referensi, routerUji, STUB_KERANGKA } from './fixture'
import { galatApi } from './galatApi'

const svc = vi.mocked(disiplinService)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

async function pasang() {
  svc.referensi.mockResolvedValue(referensi)
  svc.saya.mockResolvedValue({ peran: ['pic'], menu_petugas: true, menu_pegawai: true, menu_pengaturan: false, jumlah_tugas: 0 })
  const router = routerUji()
  await router.push('/disiplin/registrasi')
  const w = mount(RegistrasiView, { global: { plugins: [router], stubs: STUB_KERANGKA }, attachTo: document.body })
  await flushPromises()
  return { w, router }
}

async function ketik(sel: string, nilai: string): Promise<void> {
  const el = q<HTMLInputElement | HTMLTextAreaElement>(sel)!
  el.value = nilai
  el.dispatchEvent(new Event('input'))
  await flushPromises()
}

const BUDI = { nip: '199001012020121001', nama: 'Budi Contoh', jabatan: 'Analis SDM', unit: 'Bagian Contoh' }
const SITI = { nip: '198502022010122002', nama: 'Siti Contoh', jabatan: 'Pengolah Data', unit: 'Bagian Uji' }

const tunggu = (ms: number) => new Promise((r) => setTimeout(r, ms))

/** Klik "Ya, registrasi" pada ConfirmDialog (CR-261). */
async function konfirmasi(): Promise<void> {
  const ya = [...document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button')].find((b) => b.textContent?.trim() === 'Ya, registrasi')
  expect(ya, 'tombol Ya, registrasi').toBeDefined()
  ya!.click()
  await flushPromises()
}

/** Ketik kata di kotak cari pegawai `testid`, tunggu debounce, lalu klik saran yang memuat NIP. */
async function pilihPegawai(testid: string, kata: string, nip: string): Promise<void> {
  await ketik(`[data-testid="${testid}-cari"] input`, kata)
  await tunggu(350)
  await flushPromises()
  const opsi = [...document.body.querySelectorAll<HTMLElement>('[role="listbox"] [role="option"]')].find((o) => o.textContent?.includes(nip))
  expect(opsi, `saran ${nip}`).toBeDefined()
  opsi!.click()
  await flushPromises()
}

beforeEach(() => {
  resetDisiplin()
  vi.clearAllMocks()
  svc.cariPegawai.mockImplementation(async (q: string) => [BUDI, SITI].filter((p) => p.nama.toLowerCase().includes(q.toLowerCase()) || p.nip.includes(q)))
  svc.kartuTerlapor.mockResolvedValue({
    ...BUDI,
    satker: null,
    pangkat_gol: 'Penata Muda (III/a)',
    nama_atasan: 'Kabag Contoh',
    jenis_asn: 'PNS',
    penempatan: 'pusat',
    status_kepegawaian: 'CPNS',
  })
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
    expect(teks).toContain('Terlapor wajib dipilih dari pencarian pegawai.')
    expect(teks).toContain('Pelapor wajib dipilih dari pencarian pegawai.')
  })

  it('kolom pelapor mengikuti jenis: anonim tanpa NIP/nama, asal-usul bukti wajib', async () => {
    await pasang()
    expect(q('[data-testid="disiplin-reg-pelapor"]')).not.toBeNull()
    const anonim = q<HTMLInputElement>('input[type="radio"][value="anonim"]')!
    anonim.checked = true
    anonim.dispatchEvent(new Event('change'))
    await flushPromises()
    expect(q('[data-testid="disiplin-reg-pelapor"]')).toBeNull()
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
    await pilihPegawai('disiplin-reg-pelapor', 'siti', SITI.nip)
    await pilihPegawai('disiplin-reg-terlapor', 'budi', BUDI.nip)
    await ketik('[data-testid="disiplin-reg-uraian"]', 'Tidak masuk kerja')

    svc.registrasi.mockRejectedValueOnce(galatApi(422, { message: 'Isian tidak valid.', errors: { nip_terlapor: ['Terlapor harus pegawai aktif berjenis PNS atau PPPK.'] } }))
    q<HTMLButtonElement>('[data-testid="disiplin-reg-simpan"]')!.click()
    await flushPromises()
    // CR-261: Registrasi dikonfirmasi dulu (prototipe CONF_ACT.registrasi); belum ada request sebelum "Ya, registrasi".
    const dialog = q('[role="alertdialog"]')!
    expect(dialog.textContent).toContain('Registrasi temuan?')
    expect(dialog.textContent).toContain('Temuan akan diregistrasi dan nomor kasus dibentuk otomatis.')
    expect(svc.registrasi).not.toHaveBeenCalled()
    await konfirmasi()
    expect(svc.registrasi).toHaveBeenCalledWith(
      expect.objectContaining({ sumber: 1, tgl_diterima: '2026-12-01', pelapor_jenis: 'pegawai', nip_pelapor: SITI.nip, nip_terlapor: BUDI.nip }),
    )
    expect(q('[data-testid="disiplin-registrasi"]')!.textContent).toContain('Terlapor harus pegawai aktif berjenis PNS atau PPPK.')

    expect(q('[role="alertdialog"]'), 'dialog tertutup sesudah galat').toBeNull()

    svc.registrasi.mockResolvedValueOnce(detailKasus({ kasus: { id: 9, tahap: 1 } }))
    q<HTMLButtonElement>('[data-testid="disiplin-reg-simpan"]')!.click()
    await flushPromises()
    await konfirmasi()
    expect(router.currentRoute.value.fullPath).toBe('/disiplin/kasus/9')
  })

  it('K-35: cari pegawai mulai 3 huruf, saran menampilkan jabatan · unit, lalu kartu pegawai dengan tombol Ganti', async () => {
    await pasang()
    await ketik('[data-testid="disiplin-reg-terlapor-cari"] input', 'bu')
    await tunggu(350)
    expect(svc.cariPegawai).not.toHaveBeenCalled()
    expect(q('[data-testid="disiplin-reg-terlapor-cari-status"]')!.textContent).toContain('minimal 3 huruf')

    await ketik('[data-testid="disiplin-reg-terlapor-cari"] input', 'budi')
    await tunggu(350)
    await flushPromises()
    expect(svc.cariPegawai).toHaveBeenCalledWith('budi', 'terlapor')
    const opsi = document.body.querySelector<HTMLElement>('[role="listbox"] [role="option"]')!
    expect(opsi.textContent).toContain('Budi Contoh')
    expect(opsi.querySelector('[data-testid="ui-combobox-keterangan"]')!.textContent).toBe('Analis SDM · Bagian Contoh')
    opsi.click()
    await flushPromises()

    const kartu = q('[data-testid="disiplin-reg-terlapor-kartu"]')!
    expect(kartu.textContent).toContain('Budi Contoh')
    expect(kartu.textContent).toContain(BUDI.nip)
    expect(kartu.textContent).toContain('Bagian Contoh')
    expect(q('[data-testid="disiplin-reg-terlapor-cari"]')).toBeNull()
    // CR-262 (K-41): kartu terlapor memuat status kepegawaian, pangkat/golongan, atasan langsung.
    expect(svc.kartuTerlapor).toHaveBeenCalledWith(BUDI.nip)
    expect(q('[data-testid="disiplin-reg-terlapor-status"]')!.textContent).toBe('CPNS')
    expect(q('[data-testid="disiplin-reg-terlapor-pangkat"]')!.textContent).toBe('Penata Muda (III/a)')
    expect(q('[data-testid="disiplin-reg-terlapor-atasan"]')!.textContent).toBe('Kabag Contoh')

    q<HTMLButtonElement>('[data-testid="disiplin-reg-terlapor-ganti"]')!.click()
    await flushPromises()
    expect(q('[data-testid="disiplin-reg-terlapor-kartu"]')).toBeNull()
    expect(document.activeElement).toBe(q('[data-testid="disiplin-reg-terlapor-cari"] input'))
  })

  it('CR-261: hasil pencarian pegawai selalu membuka ke bawah; pelapor dicari tanpa saringan terlapor', async () => {
    const { w } = await pasang()
    const kotak = w.findAllComponents(UiCombobox)
    expect(kotak.length).toBeGreaterThanOrEqual(2)
    expect(kotak.every((k) => k.props('tetapDiBawah') === true)).toBe(true)

    await ketik('[data-testid="disiplin-reg-pelapor-cari"] input', 'siti')
    await tunggu(350)
    await flushPromises()
    expect(svc.cariPegawai).toHaveBeenCalledWith('siti', 'pelapor')
  })

  it('CR-262: kartu terlapor gagal dimuat tetap tampil dengan "—"; kartu pelapor tanpa baris tambahan', async () => {
    svc.kartuTerlapor.mockRejectedValue(new Error('x'))
    await pasang()
    await ketik('[data-testid="disiplin-reg-terlapor-cari"] input', 'budi')
    await tunggu(350)
    await flushPromises()
    document.body.querySelector<HTMLElement>('[role="listbox"] [role="option"]')!.click()
    await flushPromises()
    expect(q('[data-testid="disiplin-reg-terlapor-pangkat"]')!.textContent).toBe('—')
    expect(q('[data-testid="disiplin-reg-terlapor-status"]')!.textContent).toBe('—')
  })

  it('CR-412 (K-58 butir K): terlapor tidak aktif tampil dengan penanda, tetap dapat dipilih, kartu memuat peringatan', async () => {
    const PENSIUN = { nip: '197001012000031001', nama: 'Bambang Contoh', jabatan: 'Analis Arsip', unit: 'Bagian Arsip', aktif: false }
    svc.cariPegawai.mockResolvedValue([{ ...BUDI, aktif: true }, PENSIUN])
    svc.kartuTerlapor.mockResolvedValue({ ...PENSIUN, satker: null, pangkat_gol: 'Penata (III/c)', nama_atasan: 'Kabag Contoh', jenis_asn: 'PNS', penempatan: 'pusat', status_kepegawaian: 'PNS', aktif: false })
    await pasang()
    await ketik('[data-testid="disiplin-reg-terlapor-cari"] input', 'contoh')
    await tunggu(350)
    await flushPromises()
    const opsi = [...document.body.querySelectorAll<HTMLElement>('[role="listbox"] [role="option"]')]
    expect(opsi.map((o) => o.querySelector('[data-testid="ui-combobox-keterangan"]')!.textContent)).toEqual([
      'Analis SDM · Bagian Contoh',
      `${LABEL_TIDAK_AKTIF} · Analis Arsip · Bagian Arsip`,
    ])
    opsi[1]!.click()
    await flushPromises()
    expect(q('[data-testid="disiplin-reg-terlapor-status-aktif"]')!.textContent!.trim()).toBe('Tidak aktif di SIMPEG')
    expect(q('[data-testid="disiplin-reg-terlapor-tidak-aktif"]')!.textContent).toContain(
      'Pegawai ini berstatus tidak aktif di SIMPEG; pastikan masih dapat dijatuhi hukuman disiplin.',
    )
    expect(PESAN_TERLAPOR_TIDAK_AKTIF).toBe('Pegawai ini berstatus tidak aktif di SIMPEG; pastikan masih dapat dijatuhi hukuman disiplin.')

    q<HTMLButtonElement>('[data-testid="disiplin-reg-terlapor-ganti"]')!.click()
    await flushPromises()
    svc.kartuTerlapor.mockResolvedValue({ ...BUDI, satker: null, pangkat_gol: null, nama_atasan: null, jenis_asn: 'PNS', penempatan: 'pusat', aktif: true })
    await pilihPegawai('disiplin-reg-terlapor', 'contoh', BUDI.nip)
    expect(q('[data-testid="disiplin-reg-terlapor-tidak-aktif"]')).toBeNull()
    expect(q('[data-testid="disiplin-reg-terlapor-status-aktif"]')).toBeNull()
  })
})
