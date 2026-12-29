/**
 * Paket 0 M7 (MAKE-026) — fondasi Modul C: matriks role menu (AC-11.5), normalisasi payload string (CR-049),
 * badge/stepper dari data server, dan dialog Tangguhkan.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter, type RouteRecordRaw } from 'vue-router'

import { Role, type RoleCode } from '@/features/auth/types'

import CutiProsesDialog from '../components/CutiProsesDialog.vue'
import StatusLayananBadge from '../components/StatusLayananBadge.vue'
import TangguhkanDialog from '../components/TangguhkanDialog.vue'
import { STATUS_CUTI, tampilanStatusCuti } from '../cutiStatus'
import { CUTI_ADMIN_ROLES, CUTI_ROLES, IB_ROLES, PETUGAS_LAYANAN_ROLES, PMK_ROLES, STATUS_LAYANAN_ROLES, TB_ROLES } from '../roles'
import { LAYANAN_ROUTE, layananRoutes } from '../routes.layanan'
import { flag, normalisasiAksi, normalisasiNada, normalisasiTahap, normalisasiTampilan, num, numOrNull } from '../services/normalisasi'
import { nadaStepper, tahapKeSteps } from '../tahapStepper'

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

const SEMUA: RoleCode[] = [1, 2, 3, 4, 5, 6, 7, 8]
const menu = (daftar: readonly RoleCode[]) => SEMUA.filter((r) => daftar.includes(r))

describe('roles.ts — matriks menu PRD §6.11.2', () => {
  it('Cuti 1,2,3,6,7; Saldo/Petugas Approval 1,3', () => {
    expect(menu(CUTI_ROLES)).toEqual([1, 2, 3, 6, 7])
    expect(menu(CUTI_ADMIN_ROLES)).toEqual([1, 3])
  })

  it('CR-404: TB 1,2; IB 1,2,7 (Admin Satker dan PTT tidak terlibat)', () => {
    expect(menu(TB_ROLES)).toEqual([1, 2])
    expect(menu(IB_ROLES)).toEqual([1, 2, 7])
    expect(TB_ROLES).not.toContain(Role.PPPK)
    expect(IB_ROLES).not.toContain(Role.PTT)
  })

  it('PMK 1,2; Status Layanan 1–7; PIC hanya 1', () => {
    expect(menu(PMK_ROLES)).toEqual([1, 2])
    expect(menu(STATUS_LAYANAN_ROLES)).toEqual([1, 2, 3, 4, 5, 6, 7])
    expect(menu(PETUGAS_LAYANAN_ROLES)).toEqual([1])
  })
})

describe('routes.layanan.ts', () => {
  it('nama route tetap; halaman cuti dan PMK terdaftar (menu tersembunyi)', () => {
    expect(LAYANAN_ROUTE.STATUS).toBe('layanan-status')
    expect(LAYANAN_ROUTE.CUTI_DETAIL).toBe('layanan-cuti-detail')
    expect(layananRoutes.filter((r) => !r.redirect).map((r) => r.name)).toEqual([
      LAYANAN_ROUTE.CUTI,
      LAYANAN_ROUTE.CUTI_DETAIL,
      LAYANAN_ROUTE.CUTI_SALDO,
      LAYANAN_ROUTE.CUTI_PETUGAS_APPROVAL,
      LAYANAN_ROUTE.TB,
      LAYANAN_ROUTE.TB_DETAIL,
      LAYANAN_ROUTE.IB,
      LAYANAN_ROUTE.IB_DETAIL,
      LAYANAN_ROUTE.PMK,
      LAYANAN_ROUTE.PMK_DETAIL,
      LAYANAN_ROUTE.STATUS,
      LAYANAN_ROUTE.PETUGAS,
      LAYANAN_ROUTE.VERIFIKASI_SURAT_CUTI,
    ])
  })
})

describe('CR-362: alamat notifikasi PMK lama', () => {
  it('/layanan/pmk/:id dialihkan ke halaman detail pengajuan', async () => {
    const router = createRouter({ history: createMemoryHistory(), routes: layananRoutes.map((r) => (r.redirect ? r : { ...r, component: { template: '<i />' } })) as RouteRecordRaw[] })
    await router.push('/layanan/pmk/31')
    expect(router.currentRoute.value.fullPath).toBe('/layanan/pmk/pengajuan/31')
  })
})

describe('rute detail TB/IB', () => {
  it('id detail cocok angka lewat regex (bukan huruf d)', () => {
    const path = (name: string) => layananRoutes.find((r) => r.name === name)?.path ?? ''
    expect(path(LAYANAN_ROUTE.TB_DETAIL)).toBe('/layanan/tb/:id(\\d+)')
    expect(path(LAYANAN_ROUTE.IB_DETAIL)).toBe('/layanan/ib/:id(\\d+)')
  })
})

describe('normalisasi — payload string MySQLi', () => {
  it('num/numOrNull/flag menormalkan string', () => {
    expect(num('3')).toBe(3)
    expect(num('')).toBe(0)
    expect(num('abc', -1)).toBe(-1)
    expect(numOrNull('0')).toBe(0)
    expect(numOrNull(null)).toBeNull()
    expect(flag('1')).toBe(true)
    expect(flag('0')).toBe(false)
    expect(flag(true)).toBe(true)
  })

  it('aksi {} dari "1"/"0" menjadi boolean; bentuk salah → kosong', () => {
    expect(normalisasiAksi({ ubah: '1', hapus: '0', proses: true, tunda: 0 })).toEqual({ ubah: true, hapus: false, proses: true, tunda: false })
    expect(normalisasiAksi(null)).toEqual({})
    expect(normalisasiAksi([1])).toEqual({})
  })

  it('nada tak dikenal → secondary; tahap tak lengkap tidak melempar', () => {
    expect(normalisasiNada('success')).toBe('success')
    expect(normalisasiNada('merah')).toBe('secondary')
    expect(normalisasiTahap([{ kode: 'atasan', label: 'Atasan Langsung', state: 'current', nama_petugas: 'Budi' }, { state: 'x' }, null])).toEqual([
      { kode: 'atasan', label: 'Atasan Langsung', state: 'current', nama_petugas: 'Budi' },
      { kode: '', label: '', state: 'todo', nama_petugas: null },
      { kode: '', label: '', state: 'todo', nama_petugas: null },
    ])
    expect(normalisasiTahap(undefined)).toEqual([])
  })

  it('CR-255: state rejected dari server dipertahankan (tidak jatuh ke todo) dan diteruskan ke Stepper', () => {
    const tahap = normalisasiTahap([
      { kode: 'diajukan', label: 'Diajukan', state: 'done', nama_petugas: null },
      { kode: 'pic', label: 'Ditolak oleh Contoh PIC', state: 'rejected', nama_petugas: 'Contoh PIC' },
      { kode: 'selesai', label: 'Selesai', state: 'done', nama_petugas: null },
    ])
    expect(tahap.map((t) => t.state)).toEqual(['done', 'rejected', 'done'])
    expect(tahapKeSteps(tahap)).toEqual([
      { label: 'Diajukan', state: 'done' },
      { label: 'Ditolak oleh Contoh PIC', state: 'rejected', nama: 'Contoh PIC' },
      { label: 'Selesai', state: 'done' },
    ])
  })

  it('CR-397: nada warning tahap yang menangguhkan diteruskan ke Stepper; nilai lain diabaikan', () => {
    const tahap = normalisasiTahap([
      { kode: 'atasan', label: 'Ditangguhkan oleh Atasan Langsung', state: 'done', nama_petugas: null, nada: 'warning' },
      { kode: 'selesai', label: 'Selesai', state: 'done', nama_petugas: null, nada: 'merah' },
    ])
    expect(tahapKeSteps(tahap)).toEqual([
      { label: 'Ditangguhkan oleh Atasan Langsung', state: 'done', nada: 'warning' },
      { label: 'Selesai', state: 'done' },
    ])
  })

  it('normalisasiTampilan menggabungkan label, nada, tahap, aksi', () => {
    const t = normalisasiTampilan({
      label_status: 'Menunggu Atasan',
      nada_status: 'warning',
      tahap: [{ kode: 'diajukan', label: 'Diajukan', state: 'done', nama_petugas: null }],
      aksi: { proses: '1' },
    })
    expect(t.label_status).toBe('Menunggu Atasan')
    expect(t.nada_status).toBe('warning')
    expect(t.aksi).toEqual({ proses: true })
    expect(tahapKeSteps(t.tahap)).toEqual([{ label: 'Diajukan', state: 'done' }])
    expect(nadaStepper('warning')).toBe('warning')
    expect(nadaStepper('success')).toBe('info')
  })
})

describe('cutiStatus.ts — cadangan arti kode cuti (bukan statusRiwayat)', () => {
  it('3 = Menunggu PyB, 4 = Ditangguhkan; kode asing neutral', () => {
    expect(tampilanStatusCuti(STATUS_CUTI.DISETUJUI_AL)).toEqual({ label: 'Menunggu PyB', nada: 'info' })
    expect(tampilanStatusCuti(STATUS_CUTI.DITANGGUHKAN)).toEqual({ label: 'Ditangguhkan', nada: 'secondary' })
    expect(tampilanStatusCuti(99).nada).toBe('neutral')
  })
})

describe('StatusLayananBadge', () => {
  it('menampilkan label server dengan nada dan tooltip custom (tanpa title)', async () => {
    const wrapper = mount(StatusLayananBadge, { props: { label: 'Menunggu Atasan', nada: 'warning' }, attachTo: document.body })
    await flushPromises()
    const badge = wrapper.get('[data-testid="status-layanan-badge"]')
    expect(badge.text()).toBe('Menunggu Atasan')
    expect(badge.attributes('data-nada')).toBe('warning')
    expect(wrapper.html()).not.toContain('title=')
    expect(wrapper.find('[data-tooltip="Menunggu Atasan"]').exists()).toBe(true)
  })
})

describe('TangguhkanDialog', () => {
  async function buka(props: Record<string, unknown> = {}) {
    const wrapper = mount(TangguhkanDialog, { props: { open: true, subject: 'Cuti Tahunan', ...props }, attachTo: document.body })
    await flushPromises()
    return wrapper
  }
  const q = <T extends Element>(sel: string) => document.body.querySelector<T>(sel)

  it('mempertahankan judul aksesibel dan menghapus keterangan saldo serta pengajuan ulang', async () => {
    await buka()
    const dialog = q('[role="dialog"]')!
    expect(document.getElementById(dialog.getAttribute('aria-labelledby')!)?.textContent).toBe('Tangguhkan Cuti Tahunan')
    expect(dialog.hasAttribute('aria-describedby')).toBe(false)
    expect(dialog.textContent).not.toContain('tanpa memotong saldo')
    expect(dialog.textContent).not.toContain('mengajukan ulang')
  })

  it('alasan opsional: konfirmasi mengirim { aksi: tangguhkan, reason_note }', async () => {
    const wrapper = await buka()
    const ta = q<HTMLTextAreaElement>('[data-testid="tangguhkan-reason"]')!
    ta.value = '  Kebutuhan dinas  '
    ta.dispatchEvent(new Event('input'))
    q<HTMLButtonElement>('[data-testid="tangguhkan-confirm"]')!.click()
    await flushPromises()
    expect(wrapper.emitted('confirm')?.[0]).toEqual([{ aksi: 'tangguhkan', reason_note: 'Kebutuhan dinas' }])
  })

  it('alasanWajib: kosong tidak terkirim dan menampilkan pesan', async () => {
    const wrapper = await buka({ alasanWajib: true })
    q<HTMLButtonElement>('[data-testid="tangguhkan-confirm"]')!.click()
    await flushPromises()
    expect(wrapper.emitted('confirm')).toBeUndefined()
    expect(q('[data-testid="tangguhkan-reason-error"]')?.textContent).toContain('wajib')
  })

  it('alasan lebih dari 255 byte ditolak', async () => {
    const wrapper = await buka()
    const ta = q<HTMLTextAreaElement>('[data-testid="tangguhkan-reason"]')!
    ta.value = 'é'.repeat(130)
    ta.dispatchEvent(new Event('input'))
    q<HTMLButtonElement>('[data-testid="tangguhkan-confirm"]')!.click()
    await flushPromises()
    expect(wrapper.emitted('confirm')).toBeUndefined()
    expect(q('[data-testid="tangguhkan-reason-error"]')?.textContent).toContain('255')
  })
})

describe('CutiProsesDialog', () => {
  async function buka(aksi: 'setujui' | 'tolak', atasNama = false) {
    const wrapper = mount(CutiProsesDialog, { props: { open: true, aksi, atasNama }, attachTo: document.body })
    await flushPromises()
    const dialog = document.querySelector('[data-testid="approval-dialog"]')!
    const alasan = dialog.querySelector<HTMLTextAreaElement>('textarea')!
    const tombol = dialog.querySelector<HTMLButtonElement>('[data-testid="approval-confirm"]')!
    return { wrapper, dialog, alasan, tombol }
  }

  it.each(['setujui', 'tolak'] as const)('%s atas nama mewajibkan alasan dan menampilkan satu pesan saat kosong', async (aksi) => {
    const { wrapper, dialog, alasan, tombol } = await buka(aksi, true)
    expect(alasan.labels[0]?.textContent?.trim()).toMatch(/^Alasan(?:\s*\*)?$/)
    expect(alasan.getAttribute('aria-required')).toBe('true')
    tombol.click()
    await flushPromises()
    expect(Array.from(dialog.querySelectorAll('[role="alert"]'), (alert) => alert.textContent?.trim())).toEqual(['Alasan wajib diisi saat memproses atas nama.'])
    expect(wrapper.emitted('confirm')).toBeUndefined()
  })

  it('setujui tanpa atas nama mengizinkan alasan kosong', async () => {
    const { wrapper, alasan, tombol } = await buka('setujui')
    expect(alasan.labels[0]?.textContent?.trim()).toBe('Alasan (opsional)')
    tombol.click()
    await flushPromises()
    expect(wrapper.emitted('confirm')).toEqual([[{ aksi: 'setujui', reason_note: '' }]])
  })

  it('CR-297: atas nama menjelaskan keputusan langsung final; tanpa atas nama tidak', async () => {
    const teks = 'Keputusan ini langsung final tanpa persetujuan lanjutan'
    const { dialog, wrapper } = await buka('setujui', true)
    expect(dialog.textContent).toContain(teks)
    wrapper.unmount()
    const biasa = await buka('setujui')
    expect(biasa.dialog.textContent).not.toContain(teks)
  })
})

describe('tahapKeSteps — caption hanya dari data server (CR-248)', () => {
  it('tanpa nama_petugas/waktu: keluaran sama persis dengan sebelum CR-248 (tanpa kunci tambahan)', async () => {
    const { tahapKeSteps } = await import('../tahapStepper')
    expect(tahapKeSteps([{ kode: 'a', label: 'Diajukan', state: 'done', nama_petugas: null }])).toEqual([{ label: 'Diajukan', state: 'done' }])
    expect(tahapKeSteps([{ kode: 'a', label: 'Diajukan', state: 'done', nama_petugas: null, waktu: null }])).toEqual([{ label: 'Diajukan', state: 'done' }])
    expect(tahapKeSteps([{ kode: 'a', label: 'Diajukan', state: 'done', nama_petugas: '', waktu: '' }])).toEqual([{ label: 'Diajukan', state: 'done' }])
  })

  it('dengan nama_petugas dan waktu: diteruskan; waktu tak terbaca tidak dipasang', async () => {
    const { tahapKeSteps } = await import('../tahapStepper')
    const [satu] = tahapKeSteps([{ kode: 'a', label: 'Diajukan', state: 'done', nama_petugas: 'Pegawai Contoh', waktu: '2026-11-01 08:15:00' }])
    expect(satu.nama).toBe('Pegawai Contoh')
    expect(typeof satu.waktu).toBe('string')
    expect(satu.waktu).toContain('2026')
    const [dua] = tahapKeSteps([{ kode: 'b', label: 'Atasan', state: 'current', nama_petugas: 'Atasan Contoh', waktu: 'bukan-tanggal' }])
    expect(dua).toEqual({ label: 'Atasan', state: 'current', nama: 'Atasan Contoh' })
  })
})
