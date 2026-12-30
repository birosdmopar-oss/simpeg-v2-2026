/**
 * MAKE-507 — Panel Tahap 3–5 (PRD §7.6): AC-D06.1 chip saran + diktum, AC-D06.2 jenis hukuman mengikuti status terlapor, AC-D06.3
 * keyboard & ARIA editor ketentuan; aturan §6.2 yang dipakai panel: K-42 indikasi pidana tanpa bawaan, D3.3 tanpa pemeriksaan,
 * D2.2 diganti dengan alasan versi apa pun, selain K04 = peringatan (AC-D05.10, penyisiran 4 CR-412), pejabat penetap hanya matriks aktif + ditetapkan (AC-D05.5), K-44 Plt/Plh (petunjuk
 * klien + galat 422 server di kolom), itikad buruk Tahap 5 (K-31/K-43), "Lengkapi", tenggat P02, ConfirmDialog, 409. NIP fiktif.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/disiplin.service', async (asli) => {
  const mod = await asli<typeof import('../services/disiplin.service')>()
  return {
    ...mod,
    disiplinService: {
      saya: vi.fn(),
      referensi: vi.fn(),
      detail: vi.fn(),
      isian: vi.fn(),
      selesaikan: vi.fn(),
      bukaKembali: vi.fn(),
      pelapor: vi.fn(),
      riwayat: vi.fn(),
      daftar: vi.fn(),
      unggahDokumen: vi.fn(),
      unduhBerkas: vi.fn(),
      cariPegawai: vi.fn(),
    },
  }
})

import { CATATAN_PENANDATANGAN, CATATAN_SK_RIWAYAT, PESAN_PLT, PESAN_SURAT_TUGAS } from '../constants'
import { diktumKetentuan, labelKetentuan, melanggarPlt } from '../kasus'
import { disiplinService } from '../services/disiplin.service'
import { muatSaya, resetDisiplin } from '../stores/disiplin'
import type { Analisis, DetailKasus, JenisHukuman, Kasus, Keputusan, Pemeriksaan, ReferensiDisiplin } from '../types'
import DetailKasusView from '../views/DetailKasusView.vue'

import { detailKasus, referensi as referensiDasar, routerUji, terlapor, STUB_KERANGKA } from './fixture'
import { galatApi } from './galatApi'

const svc = vi.mocked(disiplinService)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)
const qs = (sel: string) => [...document.body.querySelectorAll<HTMLElement>(sel)]

const jenis = (id: number, untuk: 'PNS' | 'PPPK', tingkat: JenisHukuman['tingkat'], nama: string, ubah: Partial<JenisHukuman> = {}): JenisHukuman => ({
  id,
  untuk,
  tingkat,
  kelompok: null,
  nama,
  dasar: `Dasar ${nama}`,
  masa_bulan: tingkat === 'ringan' ? 0 : 12,
  persen_tunkin: null,
  upaya: 'keberatan',
  blokir_kgb_pangkat: tingkat !== 'ringan',
  blokir_promosi: tingkat !== 'ringan',
  berdampak_keuangan: false,
  keterangan_keuangan: null,
  pemberhentian: false,
  status: 1,
  ...ubah,
})

const referensi: ReferensiDisiplin = {
  ...referensiDasar,
  pola: [
    { kode: 5, label: 'Mengintervensi promosi, mutasi, seleksi' },
    { kode: 6, label: 'Menggunakan rantai komando' },
    { kode: 0, label: 'Di luar Tabel 1 (lainnya)' },
  ],
  keterkaitan: [
    { kode: 'sangat_kuat', label: 'Sangat kuat' },
    { kode: 'kuat', label: 'Kuat' },
    { kode: 'pendukung', label: 'Pendukung' },
    { kode: 'tidak_terkait', label: 'Tidak terkait Tabel 1' },
  ],
  kode_alasan: [
    ...referensiDasar.kode_alasan,
    { kode: 'K03', alasan: 'Koreksi isi dokumen', kelompok: 'versi', status: 1 },
    { kode: 'K04', alasan: 'Perubahan susunan tim pemeriksa', kelompok: 'versi', status: 1 },
  ],
  jenis_dokumen: [
    ...referensiDasar.jenis_dokumen,
    ...['D3.1', 'D3.2', 'D3.3', 'D3.4', 'D3.5'].map((kode) => ({ kode, nama: `Dokumen ${kode}`, tahap: 3, jalur: 'semua', status: 1 })),
    { kode: 'D4.1', nama: 'Hasil analisis', tahap: 4, jalur: 'semua', status: 1 },
    { kode: 'D5.1', nama: 'Keputusan bertanda tangan', tahap: 5, jalur: 'semua', status: 1 },
  ],
  jenis_hukuman: {
    PNS: [
      jenis(1, 'PNS', 'ringan', 'Teguran lisan'),
      jenis(2, 'PNS', 'sedang', 'Penundaan kenaikan gaji berkala selama 1 tahun', { berdampak_keuangan: true }),
      jenis(3, 'PNS', 'berat', 'Penurunan jabatan setingkat lebih rendah selama 12 bulan'),
      jenis(4, 'PNS', 'sedang', 'Pemotongan tunjangan kinerja 25% selama 6 bulan', { kelompok: 'ditunda', status: 2 }),
    ],
    PPPK: [jenis(11, 'PPPK', 'ringan', 'Teguran lisan'), jenis(12, 'PPPK', 'berat', 'Pemutusan hubungan perjanjian kerja')],
  },
  penetap: [
    { id: 21, penetap: 'Menteri Pariwisata (PPK)', level: 'ppk', pemutus: 'Badan Pertimbangan ASN' },
    { id: 22, penetap: 'Sekretaris Kementerian', level: 'jptm', pemutus: 'Menteri Pariwisata (PPK)' },
  ],
}

const pemeriksaan = (ubah: Partial<Pemeriksaan> = {}): Pemeriksaan => ({
  pelaksanaan: null,
  indikasi_pidana: null,
  pola_utama: 5,
  pola_lainnya_uraian: null,
  pola_pendukung: [],
  keterkaitan: null,
  rekomendasi: null,
  dampak: null,
  hal_memberatkan: null,
  hal_meringankan: null,
  ketentuan: [],
  diktum_ketentuan: null,
  saran_ketentuan: [
    { peraturan: 'PP 94/2021', pasal: '5', ayat: null, huruf: 'a', angka: null, label: 'Pasal 5 huruf a', dipilih: false },
    { peraturan: 'PP 94/2021', pasal: '3', ayat: null, huruf: 'd', angka: null, label: 'Pasal 3 huruf d', dipilih: false },
  ],
  catatan_tabel: null,
  diubah_pada: null,
  ...ubah,
})

const analisis = (ubah: Partial<Analisis> = {}): Analisis => ({
  usulan_tingkat: null,
  pejabat: null,
  catatan_kepegawaian: null,
  catatan_hukum: null,
  diubah_pada: null,
  ...ubah,
})

const keputusan = (ubah: Partial<Keputusan> = {}): Keputusan => ({
  nomor: 'KEP-01/2026',
  tanggal: '2026-12-14',
  hasil: 'terbukti',
  pejabat_penetap: 'Sekretaris Kementerian',
  pemutus_keberatan: 'Menteri Pariwisata (PPK)',
  penandatangan: null,
  penandatangan_sebagai: null,
  id_jenis_hukuman: 1,
  pelanggaran: 'Pasal 5 huruf a Peraturan Pemerintah Nomor 94 Tahun 2021',
  dampak_keuangan: 'Tidak ada',
  hukuman: null,
  diputus_pada: null,
  diubah_pada: null,
  ...ubah,
})

function detail(
  tahap: 3 | 4 | 5,
  isian: { pemeriksaan?: Pemeriksaan; analisis?: Analisis | null; keputusan?: Keputusan | null } = {},
  ubah: { kasus?: Partial<Kasus>; kurang?: { isian: string[]; dokumen: string[] }; galat?: Record<string, string> } = {},
): DetailKasus {
  const d = detailKasus({ kasus: { tahap, ...ubah.kasus }, kurang: ubah.kurang })
  d.isian = {
    verifikasi: d.isian!.verifikasi,
    pemeriksaan: isian.pemeriksaan ?? pemeriksaan({ pelaksanaan: 'bap', indikasi_pidana: 'tidak', keterkaitan: 'kuat', rekomendasi: 'terbukti', dampak: 'unit' }),
    analisis: isian.analisis === undefined ? (tahap >= 4 ? analisis() : null) : isian.analisis,
    keputusan: isian.keputusan === undefined ? (tahap === 5 ? keputusan() : null) : isian.keputusan,
  }
  if (ubah.galat && d.kelengkapan) d.kelengkapan.galat = ubah.galat
  return d
}

async function pasang(d: DetailKasus, peran: ('pic' | 'keuangan')[] = ['pic']) {
  svc.saya.mockResolvedValue({ peran, menu_petugas: true, menu_pegawai: true, menu_pengaturan: false, jumlah_tugas: 0 })
  svc.referensi.mockResolvedValue(referensi)
  svc.detail.mockResolvedValue(d)
  await muatSaya()
  const router = routerUji()
  await router.push('/disiplin/kasus/7')
  const w = mount(DetailKasusView, { props: { idKasus: 7 }, global: { plugins: [router], stubs: STUB_KERANGKA }, attachTo: document.body })
  await flushPromises()
  return w
}

async function pilihRadio(wadah: string, nilai: string): Promise<void> {
  const r = q<HTMLInputElement>(`[data-testid="${wadah}"] input[value="${nilai}"]`)!
  r.checked = true
  r.dispatchEvent(new Event('change'))
  await flushPromises()
}

/** Label opsi UiSelect dari cermin `<select>` tersembunyi (tanpa placeholder). */
const opsiSelect = (testid: string) =>
  [...document.body.querySelectorAll<HTMLOptionElement>(`[data-testid="${testid}"] select option`)].filter((o) => o.value !== '').map((o) => o.textContent?.trim())

async function pilihSelect(testid: string, teks: string): Promise<void> {
  q<HTMLElement>(`[data-testid="${testid}"] [role="combobox"]`)!.click()
  await flushPromises()
  const opsi = qs('[role="listbox"] [role="option"]').find((o) => o.textContent?.includes(teks))
  expect(opsi, `opsi ${teks}`).toBeDefined()
  opsi!.click()
  await flushPromises()
}

async function ketik(sel: string, nilai: string): Promise<HTMLInputElement> {
  const el = q<HTMLInputElement>(sel)!
  el.value = nilai
  el.dispatchEvent(new Event('input'))
  await flushPromises()
  return el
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

describe('AC-D06.1 chip saran menambah butir dan teks diktum ikut berubah', () => {
  it('klik chip saran → butir tampil sebagai chip, diktum berubah, PATCH `ketentuan` utuh', async () => {
    const d = detail(3, { pemeriksaan: pemeriksaan({ ketentuan: [{ peraturan: 'PP 94/2021', pasal: '3', ayat: null, huruf: 'e', angka: null }] }) })
    await pasang(d)
    svc.isian.mockResolvedValue(d)
    expect(q('[data-testid="disiplin-ket-diktum"]')!.textContent).toBe('Pasal 3 huruf e Peraturan Pemerintah Nomor 94 Tahun 2021')

    q<HTMLButtonElement>('[data-testid="disiplin-ket-saran-5--a"]')!.click()
    await flushPromises()

    expect(qs('[data-testid="disiplin-ket-dipilih"] li').map((li) => li.textContent?.trim())).toEqual(['Pasal 3 huruf e · PP 94/2021', 'Pasal 5 huruf a · PP 94/2021'])
    expect(q('[data-testid="disiplin-ket-diktum"]')!.textContent).toBe('Pasal 3 huruf e dan Pasal 5 huruf a Peraturan Pemerintah Nomor 94 Tahun 2021')
    expect(svc.isian).toHaveBeenCalledWith(7, 3, {
      ketentuan: [
        { peraturan: 'PP 94/2021', pasal: '3', ayat: null, huruf: 'e', angka: null },
        { peraturan: 'PP 94/2021', pasal: '5', ayat: null, huruf: 'a', angka: null },
      ],
    })
    expect(q('[data-testid="disiplin-ket-saran-5--a"]'), 'saran yang dipilih hilang dari chip saran').toBeNull()
  })

  it('"Tambah ketentuan lain" dengan Angka → label "Pasal … ayat (…) huruf … angka …" dan diktum per peraturan', async () => {
    await pasang(detail(3))
    const ket = { peraturan: 'PP 94/2021' as const, pasal: '4', ayat: '2', huruf: 'f', angka: '2' }
    svc.isian.mockImplementation(async () => detail(3, { pemeriksaan: pemeriksaan({ ketentuan: [{ ...ket, label: 'Pasal 4 ayat (2) huruf f angka 2' }] }) }))
    await ketik('[data-testid="disiplin-ket-pasal"] input', '4')
    await ketik('[data-testid="disiplin-ket-ayat"] input', '2')
    await ketik('[data-testid="disiplin-ket-huruf"] input', 'f')
    await ketik('[data-testid="disiplin-ket-angka"] input', '2')
    q<HTMLButtonElement>('[data-testid="disiplin-ket-tambah"]')!.click()
    await flushPromises()

    expect(q('[data-testid="disiplin-ket-dipilih"]')!.textContent).toContain('Pasal 4 ayat (2) huruf f angka 2 · PP 94/2021')
    expect(q('[data-testid="disiplin-ket-diktum"]')!.textContent).toBe('Pasal 4 ayat (2) huruf f angka 2 Peraturan Pemerintah Nomor 94 Tahun 2021')
    expect(svc.isian).toHaveBeenLastCalledWith(7, 3, { ketentuan: [{ peraturan: 'PP 94/2021', pasal: '4', ayat: '2', huruf: 'f', angka: '2' }] })
  })

  it('diktumKetentuan mengelompokkan per peraturan ("A, B dan C <peraturan>"; dipisah "; ")', () => {
    expect(labelKetentuan({ pasal: '11', ayat: '2', huruf: 'e', angka: null })).toBe('Pasal 11 ayat (2) huruf e')
    expect(
      diktumKetentuan([
        { peraturan: 'PP 94/2021', pasal: '4', ayat: null, huruf: 'f', angka: '2' },
        { peraturan: 'Permenparekraf 10/2024', pasal: '4', ayat: null, huruf: 'a', angka: null },
        { peraturan: 'PP 94/2021', pasal: '11', ayat: '2', huruf: 'e', angka: null },
        { peraturan: 'PP 94/2021', pasal: '14', ayat: null, huruf: 'a', angka: null },
      ]),
    ).toBe(
      'Pasal 4 huruf f angka 2, Pasal 11 ayat (2) huruf e dan Pasal 14 huruf a Peraturan Pemerintah Nomor 94 Tahun 2021; Pasal 4 huruf a Peraturan Menteri Pariwisata dan Ekonomi Kreatif/Kepala Badan Pariwisata dan Ekonomi Kreatif Nomor 10 Tahun 2024',
    )
  })

  it('saran PPPK: catatan Permenparekraf 10/2024 Ps 4; kolom tambah memakai Permenparekraf bawaan', async () => {
    await pasang(
      detail(3, {
        pemeriksaan: pemeriksaan({
          saran_ketentuan: [{ peraturan: 'Permenparekraf 10/2024', pasal: '4', ayat: null, huruf: 'a', angka: null, label: 'Pasal 4 huruf a', dipilih: false }],
        }),
      }, { kasus: { terlapor: { ...terlapor, jenis_asn: 'PPPK' } } }),
    )
    expect(q('[data-testid="disiplin-ket-saran-catatan"]')!.textContent).toContain('Permenparekraf 10/2024 Ps 4')
    expect(q('[data-testid="disiplin-ket-saran"]')!.textContent).toContain('+ Pasal 4 huruf a')
    expect(q('[data-testid="disiplin-ket-peraturan"] [role="combobox"]')!.textContent?.trim()).toBe('Permenparekraf 10/2024')
  })
})

describe('AC-D06.2 daftar jenis hukuman mengikuti status terlapor', () => {
  it('PNS: hanya jenis PNS yang aktif (ditunda nonaktif tidak muncul)', async () => {
    await pasang(detail(5))
    expect(opsiSelect('disiplin-k-jenis')).toEqual([
      'Ringan — Teguran lisan',
      'Sedang — Penundaan kenaikan gaji berkala selama 1 tahun',
      'Berat — Penurunan jabatan setingkat lebih rendah selama 12 bulan',
    ])
    expect(q('[data-testid="disiplin-k-jenis"]')!.textContent).toContain('PNS/CPNS')
  })

  it('PPPK: hanya jenis PPPK (Permenparekraf 10/2024 Ps 7)', async () => {
    await pasang(detail(5, { keputusan: keputusan({ id_jenis_hukuman: null }) }, { kasus: { terlapor: { ...terlapor, jenis_asn: 'PPPK' } } }))
    expect(opsiSelect('disiplin-k-jenis')).toEqual(['Ringan — Teguran lisan', 'Berat — Pemutusan hubungan perjanjian kerja'])
    expect(q('[data-testid="disiplin-k-jenis"]')!.textContent).toContain('Permenparekraf 10/2024 Ps 7')
  })

  it('info otomatis jenis terpilih (dasar, masa, pemblokiran, upaya) dan jalur berikutnya', async () => {
    await pasang(detail(5, { keputusan: keputusan({ id_jenis_hukuman: 2, dampak_keuangan: 'Gaji pokok tertunda', berdampak_keuangan: 'ya' }) }))
    const info = q('[data-testid="disiplin-k-info-jenis"]')!.textContent!
    expect(info).toContain('Dasar Penundaan kenaikan gaji berkala selama 1 tahun')
    expect(info).toContain('masa 12 bulan')
    expect(info).toContain('pemblokiran: KGB dan kenaikan pangkat, promosi/mutasi')
    expect(info).toContain('upaya administratif: keberatan')
    expect(q('[data-testid="disiplin-k-jalur"]')!.textContent).toContain('6 Penyampaian → 7 Eksekusi SDM → 8 Eksekusi Keuangan → 9 Penutupan')
  })

  it('CR-410 (butir E): "Berdampak keuangan?" Ya/Tidak → PATCH; teks dampak hanya tampil bila Ya; jalur mengikuti pilihan', async () => {
    const d = detail(5, { keputusan: keputusan({ id_jenis_hukuman: 2, dampak_keuangan: 'Tidak ada', berdampak_keuangan: 'tidak' }) })
    await pasang(d)
    const grup = q('[data-testid="disiplin-k-berdampak"]')!
    expect(grup.textContent).toContain('Berdampak keuangan?')
    expect(grup.querySelector<HTMLInputElement>('input[value="tidak"]')!.checked).toBe(true)
    expect(q('[data-testid="disiplin-k-dampak"]'), 'Tidak → teks dampak tidak tampil').toBeNull()
    expect(q('[data-testid="disiplin-k-jalur"]')!.textContent).toContain('7 Eksekusi SDM → 9 Penutupan')
    svc.isian.mockResolvedValue(d)
    grup.querySelector<HTMLInputElement>('input[value="ya"]')!.click()
    await flushPromises()
    expect(svc.isian).toHaveBeenLastCalledWith(7, 5, { berdampak_keuangan: 'ya' })
  })

  it('memilih jenis → PATCH `id_jenis_hukuman` saja (dampak keuangan diisi server)', async () => {
    const d = detail(5, { keputusan: keputusan({ id_jenis_hukuman: null }) })
    await pasang(d)
    svc.isian.mockResolvedValue(d)
    await pilihSelect('disiplin-k-jenis', 'Teguran lisan')
    expect(svc.isian).toHaveBeenCalledWith(7, 5, { id_jenis_hukuman: 1 })
  })
})

describe('AC-D06.3 keyboard dan ARIA editor ketentuan', () => {
  const dua = () =>
    detail(3, {
      pemeriksaan: pemeriksaan({
        ketentuan: [
          { peraturan: 'PP 94/2021', pasal: '5', ayat: null, huruf: 'a', angka: null },
          { peraturan: 'PP 94/2021', pasal: '3', ayat: null, huruf: 'd', angka: null },
        ],
      }),
    })

  it('chip terpilih dalam daftar berlabel; tombol × berlabel "Hapus …"; saran dalam group berlabel', async () => {
    await pasang(dua())
    const ul = q('[data-testid="disiplin-ket-dipilih"]')!
    expect(ul.tagName).toBe('UL')
    expect(q(`#${ul.getAttribute('aria-labelledby')}`)!.textContent).toBe('Ketentuan yang dilanggar')
    expect(qs('[data-testid="disiplin-ket-dipilih"] [data-ui="chip-remove"]').map((b) => b.getAttribute('aria-label'))).toEqual([
      'Hapus Pasal 5 huruf a PP 94/2021',
      'Hapus Pasal 3 huruf d PP 94/2021',
    ])
    expect(q('[data-testid="disiplin-ket-dipilih"] [data-ui="chip-remove"]')!.tagName).toBe('BUTTON')
    // Semua saran sudah dipilih → tanpa tombol saran.
    expect(q('[data-testid="disiplin-ket-saran"]')!.textContent).toContain('Semua saran sudah dipilih.')
    expect(q('[data-testid="disiplin-ket-beberapa"]')).not.toBeNull()
  })

  it('hapus chip → butir hilang, PATCH, fokus pindah ke tombol hapus berikutnya', async () => {
    const d = dua()
    await pasang(d)
    svc.isian.mockImplementation(() => new Promise(() => {}))
    qs('[data-testid="disiplin-ket-dipilih"] [data-ui="chip-remove"]')[0]!.click()
    await flushPromises()
    expect(qs('[data-testid="disiplin-ket-dipilih"] li').map((li) => li.textContent?.trim())).toEqual(['Pasal 3 huruf d · PP 94/2021'])
    expect(document.activeElement?.getAttribute('aria-label')).toBe('Hapus Pasal 3 huruf d PP 94/2021')
    expect(svc.isian).toHaveBeenCalledWith(7, 3, { ketentuan: [{ peraturan: 'PP 94/2021', pasal: '3', ayat: null, huruf: 'd', angka: null }] })
  })

  it('Enter di kolom Pasal menambah butir; butir ganda dan isian tidak valid ditolak dengan pesan (role=alert)', async () => {
    await pasang(dua())
    svc.isian.mockImplementation(() => new Promise(() => {}))
    const pasal = await ketik('[data-testid="disiplin-ket-pasal"] input', '5')
    await ketik('[data-testid="disiplin-ket-huruf"] input', 'A')
    pasal.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }))
    await flushPromises()
    expect(q('[data-testid="disiplin-ket-galat-baru"]')!.textContent).toBe('Ketentuan ini sudah ada di daftar.')
    expect(q('[data-testid="disiplin-ket-galat-baru"]')!.getAttribute('role')).toBe('alert')

    await ketik('[data-testid="disiplin-ket-huruf"] input', 'b-1')
    pasal.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }))
    await flushPromises()
    expect(q('[data-testid="disiplin-ket-galat-baru"]')!.textContent).toContain('hanya huruf atau angka')

    await ketik('[data-testid="disiplin-ket-huruf"] input', 'b')
    pasal.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }))
    await flushPromises()
    expect(q('[data-testid="disiplin-ket-dipilih"]')!.textContent).toContain('Pasal 5 huruf b · PP 94/2021')
    expect(pasal.value, 'kolom dikosongkan sesudah menambah').toBe('')
  })

  it('galat server `errors.ketentuan` tampil di editor', async () => {
    await pasang(detail(3, {}, { galat: { ketentuan: 'Ketentuan ganda: Pasal 5 huruf a.' } }))
    expect(q('[data-testid="disiplin-ket-galat"]')!.textContent).toBe('Ketentuan ganda: Pasal 5 huruf a.')
  })
})

describe('Tahap 3 · Pemeriksaan', () => {
  it('K-42: indikasi pidana tanpa pilihan bawaan; "Lengkapi" dari kurang; tenggat dengan sisa HK', async () => {
    await pasang(
      detail(3, { pemeriksaan: pemeriksaan() }, { kurang: { isian: ['pelaksanaan', 'indikasi_pidana', 'ketentuan'], dokumen: ['D3.1'] } }),
    )
    expect(qs('[data-testid="disiplin-p-pidana"] input').every((r) => !(r as HTMLInputElement).checked)).toBe(true)
    expect(q('[data-testid="disiplin-p-pidana"]')!.textContent).toContain('Wajib dijawab; tidak ada pilihan bawaan.')
    expect(q('[data-testid="disiplin-lengkapi"]')!.textContent).toBe('Lengkapi: dokumen D3.1, pelaksanaan pemeriksaan, indikasi pidana, ketentuan yang dilanggar')
    expect(q('[data-testid="disiplin-panel-tahap"]')!.textContent).toContain('Tenggat: 20 Des 2026 · sisa 5 HK')
    expect(q('[data-testid="disiplin-cara-mengisi"]')!.textContent).toContain('ganti D2.2 dengan surat tugas perubahan (alasan K04)')
  })

  it('pilih indikasi pidana → PATCH; "tanpa" pemeriksaan → catatan D3.3 tidak diwajibkan', async () => {
    const d = detail(3, { pemeriksaan: pemeriksaan({ pelaksanaan: 'tanpa' }) })
    await pasang(d)
    svc.isian.mockResolvedValue(d)
    expect(q('[data-testid="disiplin-p-tanpa"]')!.textContent).toContain('BAP (D3.3) tidak diwajibkan')
    await pilihRadio('disiplin-p-pidana', 'ada')
    expect(svc.isian).toHaveBeenCalledWith(7, 3, { indikasi_pidana: 'ada' })
  })

  it('AC-D05.10 + penyisiran 4 (CR-412): D2.2 tampil di dokumen Tahap 3; dialog ganti versi menawarkan semua alasan versi', async () => {
    const d = detail(3)
    d.dokumen = [
      {
        kode: 'D2.2',
        nama: 'Surat tugas pemeriksaan',
        aktif: {
          id: 91,
          id_kasus: 7,
          kode: 'D2.2',
          versi: 1,
          nomor: null,
          tanggal: null,
          penandatangan: null,
          kode_alasan: null,
          nama_berkas: 'surat-tugas.pdf',
          ukuran: 2048,
          mime: 'application/pdf',
          diunggah_peran: 'pic',
          dibuat_pada: '2026-12-10T02:00:00Z',
        },
        versi: [],
      },
    ]
    await pasang(d)
    expect(q('[data-testid="disiplin-dok-D2.2"]')!.textContent).toContain('alasan K04')
    q<HTMLButtonElement>('[data-testid="disiplin-dok-unggah-D2.2"]')!.click()
    await flushPromises()
    const opsi = [...document.body.querySelectorAll<HTMLOptionElement>('[role="dialog"] select option')].filter((o) => o.value !== '').map((o) => o.value)
    expect(opsi).toEqual(['K02', 'K03', 'K04'])
  })

  it('penyisiran 4 (CR-412): D2.2 diganti dengan alasan selain K04 → peringatan di ringkasan, selesaikan tetap aktif', async () => {
    const d = detail(3, { pemeriksaan: pemeriksaan() })
    d.kelengkapan!.peringatan = [{ kolom: 'D2.2', pesan: PESAN_SURAT_TUGAS }]
    await pasang(d)
    expect(q('[data-testid="disiplin-peringatan"] li[data-kolom="D2.2"]')!.textContent).toBe(PESAN_SURAT_TUGAS)
    expect(q<HTMLButtonElement>('[data-testid="disiplin-selesaikan"]')!.disabled).toBe(false)
  })

  it('409 tahap_berubah saat PATCH → dimuat ulang dengan pesan', async () => {
    await pasang(detail(3, { pemeriksaan: pemeriksaan() }))
    svc.isian.mockRejectedValue(galatApi(409, { code: 'tahap_berubah', message: 'Tahap kasus sudah berubah.' }))
    svc.detail.mockResolvedValue(detail(4))
    await pilihRadio('disiplin-p-pelaksanaan', 'bap')
    expect(q('[data-testid="disiplin-konflik"]')!.textContent).toContain('Tahap kasus sudah berubah')
    expect(q('[data-testid="disiplin-isian-analisis"]'), 'data terbaru (Tahap 4) tampil').not.toBeNull()
  })
})

describe('Tahap 4 · Analisis', () => {
  it('usulan termasuk "Tidak terbukti"; pejabat hanya baris matriks aktif + ditetapkan; ringkasan Tahap 3', async () => {
    const d = detail(4, { pemeriksaan: pemeriksaan({ pelaksanaan: 'tanpa', diktum_ketentuan: 'Pasal 5 huruf a Peraturan Pemerintah Nomor 94 Tahun 2021' }) })
    await pasang(d)
    expect(qs('[data-testid="disiplin-a-usulan"] input').map((r) => (r as HTMLInputElement).value)).toEqual(['ringan', 'sedang', 'berat', 'tidak_terbukti'])
    expect(opsiSelect('disiplin-a-pejabat')).toEqual(['Menteri Pariwisata (PPK)', 'Sekretaris Kementerian'])
    const ringkas = q('[data-testid="disiplin-a-ringkasan"]')!.textContent!
    expect(ringkas).toContain('Tanpa pemeriksaan')
    expect(ringkas).toContain('Pasal 5 huruf a Peraturan Pemerintah Nomor 94 Tahun 2021')

    svc.isian.mockResolvedValue(d)
    await pilihRadio('disiplin-a-usulan', 'tidak_terbukti')
    expect(svc.isian).toHaveBeenCalledWith(7, 4, { usulan_tingkat: 'tidak_terbukti' })
    await pilihSelect('disiplin-a-pejabat', 'Sekretaris Kementerian')
    expect(svc.isian).toHaveBeenLastCalledWith(7, 4, { id_matriks: 22 })
  })

  it('pejabat tersimpan yang tidak lagi aktif tetap tampil bertanda + galat server', async () => {
    await pasang(
      detail(4, { analisis: analisis({ pejabat: { id: 99, penetap: 'Pejabat Lama', pemutus: 'Pemutus Lama', sah: false } }) }, {
        galat: { id_matriks: 'Pejabat tidak ada di matriks kewenangan aktif.' },
      }),
    )
    expect(opsiSelect('disiplin-a-pejabat')).toContain('Pejabat Lama (tidak aktif di matriks)')
    expect(q('[data-testid="disiplin-a-pejabat"]')!.textContent).toContain('Pejabat tidak ada di matriks kewenangan aktif.')
  })
})

describe('Tahap 5 · K-44 (CR-409) Plt/Plh + sedang/berat = peringatan, bukan penolakan', () => {
  it('melanggarPlt: plt/plh + terbukti + sedang/berat saja', () => {
    expect(melanggarPlt('plt', 'terbukti', { tingkat: 'berat' })).toBe(true)
    expect(melanggarPlt('plh', 'terbukti', { tingkat: 'sedang' })).toBe(true)
    expect(melanggarPlt('plt', 'terbukti', { tingkat: 'ringan' })).toBe(false)
    expect(melanggarPlt('plt', 'tidak_terbukti', { tingkat: 'berat' })).toBe(false)
    expect(melanggarPlt(null, 'terbukti', { tingkat: 'berat' })).toBe(false)
    expect(melanggarPlt('definitif', 'terbukti', { tingkat: 'berat' })).toBe(false)
  })

  it('CR-412 (K-58 butir J): "Pejabat definitif lain" dapat dipilih; definitif + berat tanpa peringatan SE BKN', async () => {
    expect(CATATAN_PENANDATANGAN).toContain('Plt, Plh, atau pejabat definitif lain')
    const d = detail(5, { keputusan: keputusan({ id_jenis_hukuman: 3, penandatangan: 'Kepala Biro Lain Contoh', penandatangan_sebagai: 'definitif' }) })
    const w = await pasang(d)
    expect(q('[data-testid="disiplin-k-penandatangan"]')!.textContent).toContain(CATATAN_PENANDATANGAN)
    expect(q('[data-testid="disiplin-k-ttd-sebagai"]')!.textContent).toContain('Pejabat definitif lain')
    expect(q('[data-testid="disiplin-k-ttd-peringatan"]')).toBeNull()
    w.unmount()
    const d2 = detail(5, { keputusan: keputusan({ penandatangan: 'Kepala Biro Lain Contoh', penandatangan_sebagai: null }) })
    await pasang(d2)
    svc.isian.mockResolvedValue(d2)
    await pilihSelect('disiplin-k-ttd-sebagai', 'Pejabat definitif lain')
    expect(svc.isian).toHaveBeenCalledWith(7, 5, { penandatangan_sebagai: 'definitif' })
  })

  it('Plt + berat → peringatan di bawah "Menandatangani sebagai" (bukan galat merah); Plt + ringan tanpa peringatan', async () => {
    expect(PESAN_PLT).toBe('Menurut SE Kepala BKN Nomor 1/SE/I/2021, Plt/Plh hanya berwenang menjatuhkan hukuman disiplin tingkat ringan.')
    const d = detail(5, { keputusan: keputusan({ id_jenis_hukuman: 3, penandatangan: 'Plt. Kepala Biro Contoh', penandatangan_sebagai: 'plt' }) })
    d.kelengkapan!.peringatan = [{ kolom: 'penandatangan_sebagai', pesan: PESAN_PLT }]
    const w = await pasang(d)
    const kolom = q('[data-testid="disiplin-k-ttd-sebagai"]')!
    expect(kolom.querySelector('[role="combobox"]')!.getAttribute('aria-invalid')).toBeNull()
    expect(q('[data-testid="disiplin-k-ttd-peringatan"]')!.textContent).toContain(PESAN_PLT)
    // Peringatan Plt tampil di kolomnya saja, tidak diulang di ringkasan; tombol selesaikan tetap aktif.
    expect(q('[data-testid="disiplin-peringatan"]')).toBeNull()
    expect(q<HTMLButtonElement>('[data-testid="disiplin-selesaikan"]')!.disabled).toBe(false)

    w.unmount()
    await pasang(detail(5, { keputusan: keputusan({ id_jenis_hukuman: 1, penandatangan: 'Plt. Kepala Biro Contoh', penandatangan_sebagai: 'plt' }) }))
    expect(q('[data-testid="disiplin-k-ttd-peringatan"]')).toBeNull()
  })

  it('peringatan kolom lain tampil di ringkasan "Peringatan" dekat tombol selesaikan', async () => {
    const d = detail(5)
    d.kelengkapan!.peringatan = [{ kolom: 'tgl_penyampaian', pesan: 'Tanggal penyampaian lebih awal dari tanggal keputusan; pastikan sesuai dokumen.' }]
    await pasang(d)
    const ringkas = q('[data-testid="disiplin-peringatan"]')!
    expect(ringkas.getAttribute('role')).toBe('alert')
    expect(ringkas.textContent).toContain('tidak menghalangi penyelesaian tahap')
    expect(ringkas.querySelector('li[data-kolom="tgl_penyampaian"]')!.textContent).toContain('pastikan sesuai dokumen')
  })

  it('isi penandatangan sebagai → PATCH; "Lengkapi" memakai label Tahap 5', async () => {
    const d = detail(5, { keputusan: keputusan({ hasil: null }) }, { kurang: { isian: ['hasil', 'penandatangan'], dokumen: ['D5.1'] } })
    await pasang(d)
    expect(q('[data-testid="disiplin-lengkapi"]')!.textContent).toBe('Lengkapi: dokumen D5.1, hasil keputusan, nama/jabatan penandatangan')
    svc.isian.mockResolvedValue(d)
    await pilihSelect('disiplin-k-ttd-sebagai', 'Plh (Pelaksana Harian)')
    expect(svc.isian).toHaveBeenCalledWith(7, 5, { penandatangan_sebagai: 'plh' })
  })
})

describe('CR-266 · D5.1 memenuhi batas lampiran riwayat hukdis', () => {
  const GALAT_D51 = 'Keputusan (D5.1) akan dilampirkan ke riwayat hukuman disiplin pegawai, jadi berkasnya maksimal 5 MB.'

  it('terbukti: baris D5.1 menampilkan petunjuk batas dan galat server (role=alert)', async () => {
    await pasang(detail(5, {}, { galat: { 'D5.1': GALAT_D51 } }))
    const baris = q('[data-testid="disiplin-dok-D5.1"]')!
    expect(baris.textContent).toContain(CATATAN_SK_RIWAYAT)
    const galat = q('[data-testid="disiplin-dok-galat-D5.1"]')!
    expect(galat.textContent).toBe(GALAT_D51)
    expect(galat.getAttribute('role')).toBe('alert')
  })

  it('tidak terbukti: tanpa petunjuk batas riwayat', async () => {
    await pasang(detail(5, { keputusan: keputusan({ hasil: 'tidak_terbukti', id_jenis_hukuman: null }) }))
    expect(q('[data-testid="disiplin-dok-D5.1"]')!.textContent).not.toContain(CATATAN_SK_RIWAYAT)
    expect(q('[data-testid="disiplin-dok-galat-D5.1"]')).toBeNull()
  })
})

describe('Tahap 5 · tidak terbukti dan itikad buruk (K-31, K-43)', () => {
  it('pelapor pegawai: penanda itikad buruk tampil; dicentang → PATCH; catatan wajib; jalur 6 → 9', async () => {
    const d = detail(5, { keputusan: keputusan({ hasil: 'tidak_terbukti', id_jenis_hukuman: null }) })
    await pasang(d)
    expect(q('[data-testid="disiplin-k-tidak-terbukti"]')!.textContent).toContain('memulihkan data, status kepegawaian, dan nama baik')
    expect(q('[data-testid="disiplin-k-jalur"]')!.textContent).toContain('6 Penyampaian → 9 Penutupan')
    expect(q('[data-testid="disiplin-k-jenis"]'), 'tanpa pilihan jenis hukuman').toBeNull()
    svc.isian.mockResolvedValue(detail(5, { keputusan: keputusan({ hasil: 'tidak_terbukti', id_jenis_hukuman: null }) }, { kasus: { itikad_buruk: true } }))
    const kotak = q<HTMLInputElement>('[data-testid="disiplin-k-itikad"] input[type="checkbox"]')!
    kotak.click()
    await flushPromises()
    expect(svc.isian).toHaveBeenCalledWith(7, 5, { itikad_buruk: 1 })
    expect(q('[data-testid="disiplin-k-itikad-catatan"]')!.getAttribute('aria-required')).toBe('true')
  })

  it('pelapor anonim: tanpa penanda itikad buruk, diganti catatan v31 (CR-269)', async () => {
    await pasang(detail(5, { keputusan: keputusan({ hasil: 'tidak_terbukti', id_jenis_hukuman: null }) }, { kasus: { pelapor_jenis: 'anonim' } }))
    expect(q('[data-testid="disiplin-k-itikad"]')).toBeNull()
    const catatan = q('[data-testid="disiplin-k-itikad-anonim"]')!
    expect(catatan.textContent?.trim()).toBe('Pelapor anonim: penilaian itikad buruk tidak dapat dicatat.')
    expect(catatan.getAttribute('role')).toBe('status')
  })

  it('ubah hasil ke terbukti saat itikad buruk tercentang → penanda dilepas dalam PATCH yang sama', async () => {
    const d = detail(5, { keputusan: keputusan({ hasil: 'tidak_terbukti', id_jenis_hukuman: null }) }, { kasus: { itikad_buruk: true, itikad_buruk_catatan: 'Catatan contoh' } })
    await pasang(d)
    svc.isian.mockResolvedValue(d)
    await pilihRadio('disiplin-k-hasil', 'terbukti')
    expect(svc.isian).toHaveBeenCalledWith(7, 5, { hasil: 'terbukti', itikad_buruk: 0, itikad_buruk_catatan: null })
  })
})

describe('ConfirmDialog selesaikan Tahap 3–5', () => {
  async function bukaKonfirmasi(d: DetailKasus): Promise<string> {
    await pasang(d)
    q<HTMLButtonElement>('[data-testid="disiplin-selesaikan"]')!.click()
    await flushPromises()
    return q('[role="alertdialog"]')!.textContent ?? ''
  }

  it('Tahap 5 terbukti: nama jenis + snapshot + jalur', async () => {
    const teks = await bukaKonfirmasi(detail(5))
    expect(teks).toContain('Selesaikan Tahap 5?')
    expect(teks).toContain('Keputusan KEP-01/2026 ditetapkan: Teguran lisan')
    expect(teks).toContain('6 Penyampaian → 7 Eksekusi SDM → 9 Penutupan')
  })

  it('Tahap 5 tidak terbukti: isian hukuman dikosongkan, jalur 6 → 9', async () => {
    const teks = await bukaKonfirmasi(detail(5, { keputusan: keputusan({ hasil: 'tidak_terbukti', id_jenis_hukuman: null }) }))
    expect(teks).toContain('hasil Tidak terbukti: isian hukuman dikosongkan')
    expect(teks).toContain('6 Penyampaian → 9 Penutupan')
  })

  it('Tahap 4: pejabat penetap disalin ke Tahap 5 (P02); sukses → toast & kasus Tahap 5', async () => {
    const teks = await bukaKonfirmasi(detail(4, { analisis: analisis({ usulan_tingkat: 'sedang', pejabat: { id: 22, penetap: 'Sekretaris Kementerian', pemutus: 'Menteri', sah: true } }) }))
    expect(teks).toContain('Pejabat penetap (Sekretaris Kementerian)')
    expect(teks).toContain('P02')
    svc.selesaikan.mockResolvedValue(detail(5))
    qs('button').find((b) => b.textContent?.trim() === 'Ya, selesaikan')!.click()
    await flushPromises()
    expect(svc.selesaikan).toHaveBeenCalledWith(7, 4, {})
    expect(q('[data-testid="disiplin-isian-keputusan"]')).not.toBeNull()
  })
})

describe('Biro Keuangan: tampilan baca saja tidak berubah', () => {
  it('peran keuangan → tanpa panel tahap walau kasus di Tahap 5', async () => {
    const d = detail(5)
    delete d.isian
    d.kelengkapan = null
    await pasang(d, ['keuangan'])
    expect(q('[data-testid="disiplin-panel-tahap"]')).toBeNull()
    expect(q('[data-testid="disiplin-isian-keputusan"]')).toBeNull()
  })
})

describe('K-46 pola "Di luar Tabel 1 (lainnya)" di Tahap 3 dan ringkasan Tahap 4', () => {
  const lainnya = (ubah: Partial<Pemeriksaan> = {}) =>
    pemeriksaan({ pola_utama: 0, keterkaitan: 'tidak_terkait', saran_ketentuan: [], pelaksanaan: 'bap', indikasi_pidana: 'tidak', ...ubah })

  it('pola 0: uraian wajib dengan penghitung, keterkaitan terkunci "Tidak terkait Tabel 1", saran Tabel 1 diganti catatan', async () => {
    await pasang(detail(3, { pemeriksaan: lainnya() }))
    const uraian = q<HTMLTextAreaElement>('[data-testid="disiplin-p-pola-uraian"]')!
    expect(uraian.getAttribute('aria-required')).toBe('true')
    expect(document.querySelector(`label[for="${uraian.id}"]`)!.textContent).toContain('Uraian perbuatan (di luar Tabel 1)')
    expect(document.body.textContent).toContain('0/200')

    const ket = q('[data-testid="disiplin-p-keterkaitan"]')!
    expect(ket.querySelector('[role="combobox"]')!.textContent?.trim()).toBe('Tidak terkait Tabel 1')
    expect(ket.querySelector('[role="combobox"]')!.hasAttribute('disabled'), 'keterkaitan terkunci').toBe(true)
    expect(ket.textContent).toContain('Mengikuti pola di luar Tabel 1.')

    expect(q('[data-testid="disiplin-ket-saran"]')).toBeNull()
    expect(q('[data-testid="disiplin-ket-pola-lainnya"]')!.textContent).toContain('Ketentuan diisi manual')
    expect(q('[data-testid="disiplin-ket-pasal"]'), 'tambah ketentuan manual tetap ada').not.toBeNull()
  })

  it('pola 1..13: "Tidak terkait Tabel 1" tidak ditawarkan, uraian tidak tampil', async () => {
    await pasang(detail(3))
    expect(opsiSelect('disiplin-p-keterkaitan')).toEqual(['Sangat kuat', 'Kuat', 'Pendukung'])
    expect(q('[data-testid="disiplin-p-pola-uraian"]')).toBeNull()
  })

  it('uraian disimpan saat blur (dirapikan); galat 422 tampil di kolomnya', async () => {
    const d = detail(3, { pemeriksaan: lainnya() })
    await pasang(d)
    svc.isian.mockRejectedValueOnce(
      galatApi(422, { message: 'Isian tidak valid.', errors: { pola_lainnya_uraian: ['Uraian perbuatan maksimal 200 karakter.'] } }),
    )
    const uraian = q<HTMLTextAreaElement>('[data-testid="disiplin-p-pola-uraian"]')!
    uraian.value = '  Memakai kendaraan dinas untuk keperluan pribadi (uji).  '
    uraian.dispatchEvent(new Event('input'))
    uraian.dispatchEvent(new Event('blur'))
    await flushPromises()
    expect(svc.isian).toHaveBeenCalledWith(7, 3, { pola_lainnya_uraian: 'Memakai kendaraan dinas untuk keperluan pribadi (uji).' })
    expect(document.body.textContent).toContain('Uraian perbuatan maksimal 200 karakter.')
  })

  it('CR-269: pola pendukung tersembunyi saat pola utama 0 atau kosong, tampil untuk pola 1..13', async () => {
    let w = await pasang(detail(3, { pemeriksaan: lainnya() }))
    expect(q('[data-testid="disiplin-p-pendukung"]')).toBeNull()
    w.unmount()
    w = await pasang(detail(3, { pemeriksaan: pemeriksaan({ pola_utama: null }) }))
    expect(q('[data-testid="disiplin-p-pendukung"]')).toBeNull()
    w.unmount()
    await pasang(detail(3))
    expect(q('[data-testid="disiplin-p-pendukung"]')).not.toBeNull()
  })

  it('CR-269: memilih pola 0 ikut mengosongkan pola pendukung dalam satu PATCH', async () => {
    await pasang(detail(3, { pemeriksaan: pemeriksaan({ pola_utama: 5, pola_pendukung: [2, 3] }) }))
    await pilihSelect('disiplin-p-pola', 'Di luar Tabel 1 (lainnya)')
    expect(svc.isian).toHaveBeenCalledWith(7, 3, { pola_utama: 0, pola_pendukung: [] })
  })

  it('Tahap 4: ringkasan menampilkan "Di luar Tabel 1 (lainnya): <uraian>" dan keterkaitan "Tidak terkait Tabel 1"', async () => {
    await pasang(detail(4, { pemeriksaan: lainnya({ pola_lainnya_uraian: 'Memakai kendaraan dinas (uji)', rekomendasi: 'terbukti', dampak: 'unit' }) }))
    const teks = document.body.textContent!
    expect(teks).toContain('Di luar Tabel 1 (lainnya): Memakai kendaraan dinas (uji)')
    expect(teks).toContain('Tidak terkait Tabel 1')
  })
})
