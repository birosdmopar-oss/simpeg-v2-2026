/**
 * CR-204 (permintaan Horii 02-12): baris identitas dialog "Rincian Komponen Slip Gaji" tidak boleh keluar batas.
 * Badge "Sudah Dibuka (…)" membungkus di dalam `dd` yang boleh menyempit; isi panjang lain (Satker/Unit, Jabatan) ikut
 * membungkus; lajur grid minmax(0,1fr). Data fiktif.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'

import SlipGajiDetailDialog from '../components/SlipGajiDetailDialog.vue'
import type { SlipAdmin } from '../types'

enableAutoUnmount(afterEach)

const SLIP = {
  id: '11', nip: '199001012020011001', nama: 'Budi Santoso', periode: '2026-09', label: 'September 2026', dibuka: true,
  viewed_at: '2026-10-04T03:00:00Z', viewed_at_wib: '4 Oktober 2026, 10:00 WIB', viewed_ip: '10.0.0.9',
  rincian: { gjpokok: '3000000.00' },
  ringkasan: { jumlah_penghasilan_gpp: '3000000.00', jumlah_potongan_gpp: '0.00', bersih_gpp: '3000000.00', bersih_tk: '0.00', bersih_2: '0.00', uang_makan: '0.00', total_penghasilan: '3000000.00' },
  uang_makan: { nominal: '0.00', hari: '0', periode_kehadiran: null, tersedia: false },
  aksi: { lihat: true, cetak: true, koreksi: true, buka_ulang: true },
  pegawai: {
    nip: '199001012020011001', nama: 'Budi Santoso, S.E.', pangkat: 'Penata / III/c',
    jabatan: 'Analis Kebijakan Ahli Muda pada Bagian Perencanaan dan Pengelolaan Program Uji',
    unit: 'Biro Uji', satker: 'Satuan Kerja Uji dengan Nama yang Sangat Panjang Sekali',
  },
} as unknown as SlipAdmin

async function buka(slip: SlipAdmin) {
  mount(SlipGajiDetailDialog, { props: { open: true, slip }, attachTo: document.body })
  await flushPromises()
  const identitas = document.body.querySelector<HTMLElement>('[data-testid="slip-detail-identitas"]')
  if (!identitas) throw new Error('identitas tidak dirender')
  return identitas
}

describe('SlipGajiDetailDialog — Status Slip tidak keluar batas (CR-204)', () => {
  it('Sudah Dibuka: dd status min-w-0 + flex-wrap; badge membungkus (bukan nowrap/elipsis); teks tetap sama', async () => {
    const identitas = await buka(SLIP)
    const dd = identitas.querySelector<HTMLElement>('[data-testid="slip-detail-status"]')
    expect(dd?.classList).toContain('min-w-0')
    expect(dd?.classList).toContain('flex-wrap')
    const badge = dd?.firstElementChild as HTMLElement
    expect(badge.classList).toContain('whitespace-normal')
    expect(badge.classList).toContain('max-w-full')
    expect(badge.classList).not.toContain('whitespace-nowrap')
    expect(badge.querySelector('.truncate')).toBeNull()
    expect(badge.textContent?.trim()).toBe('Sudah Dibuka (4 Oktober 2026, 10:00 WIB)')
  })

  it('Belum Dibuka: teks badge tetap', async () => {
    const identitas = await buka({ ...SLIP, dibuka: false, viewed_at_wib: null } as SlipAdmin)
    expect(identitas.querySelector('[data-testid="slip-detail-status"]')?.textContent?.trim()).toBe('Belum Dibuka')
  })

  it('lajur grid minmax(0,1fr); setiap baris dan dd identitas boleh menyempit (Satker/Unit, Jabatan panjang membungkus)', async () => {
    const identitas = await buka(SLIP)
    expect(identitas.className).toContain('sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]')
    const baris = [...identitas.children] as HTMLElement[]
    expect(baris).toHaveLength(8)
    for (const b of baris) expect(b.classList).toContain('min-w-0')
    for (const dd of identitas.querySelectorAll('dd')) expect(dd.classList).toContain('min-w-0')
    const teks = (label: string) =>
      baris.find((b) => b.querySelector('dt')?.textContent === label)?.querySelector('dd') as HTMLElement
    expect(teks('Satker/Unit').classList).toContain('break-words')
    expect(teks('Jabatan').classList).toContain('break-words')
    expect(teks('Jabatan').textContent).toBe(SLIP.pegawai.jabatan)
  })

  it('< sm label di atas nilai (nilai selebar kotak), ≥ sm berdampingan; NIP tidak dipotong di tengah angka', async () => {
    const identitas = await buka(SLIP)
    for (const b of [...identitas.children] as HTMLElement[]) {
      expect([...b.classList]).toEqual(expect.arrayContaining(['flex-col', 'sm:flex-row']))
      expect(b.querySelector('dt')?.classList).toContain('sm:w-28')
    }
    const nip = [...identitas.querySelectorAll('dd')].find((d) => d.textContent === SLIP.nip)
    expect(nip?.classList).not.toContain('break-words')
  })
})
