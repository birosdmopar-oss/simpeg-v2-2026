/**
 * MAKE-083 — admin form digital: daftar + menu ⋮ (urutan aksi AGENTS.md bagian 1, `data-action`), ubah status, hapus lewat
 * ConfirmDialog; editor (tambah/urut/hapus pertanyaan, payload, terkunci = baca-saja); rekap kolom dinamis dari skema.
 */
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

const s = vi.hoisted(() => ({
  svc: {
    daftar: vi.fn(),
    setStatus: vi.fn(),
    hapus: vi.fn(),
    detail: vi.fn(),
    buat: vi.fn(),
    ubah: vi.fn(),
    opsiUnitSatker: vi.fn(),
    target: vi.fn(),
    respons: vi.fn(),
    unduhXlsx: vi.fn(),
    unduhBerkas: vi.fn(),
  },
}))
vi.mock('../services/formDigital.service', () => ({ formDigitalService: s.svc }))
vi.mock('@/features/kepegawaian/services/pegawai.service', () => ({ pegawaiService: { list: vi.fn().mockResolvedValue({ items: [] }) } }))

import { UiSelect, UiTextField, useToast } from '@/shared/ui'

import FormDigitalEditorDialog from '../components/FormDigitalEditorDialog.vue'
import FormDigitalTargetDialog from '../components/FormDigitalTargetDialog.vue'
import { formDigitalRoutes } from '../routes'
import type { FormDetail, FormRingkas } from '../types'
import FormDigitalKelolaView from '../views/FormDigitalKelolaView.vue'
import FormDigitalResponsView from '../views/FormDigitalResponsView.vue'

const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)
const semua = (sel: string) => [...document.body.querySelectorAll<HTMLElement>(sel)]

const baris = (id: number, extra: Partial<FormRingkas> = {}): FormRingkas => ({
  id,
  judul_form: `Form ${id}`,
  tgl_mulai: '2026-11-01',
  tgl_akhir: '2026-11-30',
  order: 1,
  keterangan: null,
  status: 1,
  jumlah_target: 3,
  sudah_mengisi: 1,
  belum_mengisi: 2,
  jumlah_jawaban: 1,
  terkunci: true,
  ...extra,
})

function router() {
  return createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { render: () => null } }, ...formDigitalRoutes] })
}

async function aksi(testid: string): Promise<string[]> {
  q<HTMLElement>(`[data-testid="${testid}"]`)!.dispatchEvent(new MouseEvent('pointerdown', { bubbles: true, button: 0 }))
  q<HTMLElement>(`[data-testid="${testid}"]`)!.click()
  await flushPromises()
  return semua('[data-action]').map((e) => e.getAttribute('data-action') ?? '')
}

beforeEach(() => {
  useToast().clear()
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  for (const fn of Object.values(s.svc)) fn.mockClear()
  s.svc.daftar.mockResolvedValue({ items: [baris(5), baris(6, { status: 2, terkunci: false, jumlah_jawaban: 0 })], total: 2, page: 1, per_page: 20 })
  s.svc.opsiUnitSatker.mockResolvedValue([{ value: '0', label: 'Seluruh kementerian' }])
  s.svc.setStatus.mockResolvedValue(undefined)
  s.svc.hapus.mockResolvedValue(undefined)
})

describe('FormDigitalKelolaView', () => {
  it('menu ⋮ mengikuti urutan baku dan status menentukan Aktifkan/Nonaktifkan', async () => {
    mount(FormDigitalKelolaView, { global: { plugins: [router()], stubs: { FormDigitalEditorDialog: true, FormDigitalTargetDialog: true } }, attachTo: document.body })
    await flushPromises()

    expect(q('[data-testid="form-digital-actions-5"]')?.getAttribute('aria-label')).toBe('Aksi untuk Form 5')
    expect(await aksi('form-digital-actions-5')).toEqual(['edit', 'deactivate', 'respons', 'target', 'delete'])
    q<HTMLElement>('[data-action="deactivate"]')!.click()
    await flushPromises()
    expect(s.svc.setStatus).toHaveBeenCalledWith(5, 2)
  })

  const toasts = () => useToast().items.value.map((t) => ({ type: t.type, message: t.message }))
  const pasangKelola = async () => {
    const w = mount(FormDigitalKelolaView, { global: { plugins: [router()], stubs: { FormDigitalEditorDialog: true, FormDigitalTargetDialog: true } }, attachTo: document.body })
    await flushPromises()
    return w
  }

  it('ubah status sukses → toast.success persis, tanpa notice lama', async () => {
    await pasangKelola()
    await aksi('form-digital-actions-5')
    q<HTMLElement>('[data-action="deactivate"]')!.click()
    await flushPromises()
    expect(toasts()).toEqual([{ type: 'success', message: 'Form dinonaktifkan.' }])
    expect(q('[role="status"]')).toBeNull()
  })

  it('ubah status gagal → toast.error, tanpa galat-muat, daftar tetap tampil', async () => {
    s.svc.setStatus.mockRejectedValue(new Error('x'))
    const w = await pasangKelola()
    await aksi('form-digital-actions-5')
    q<HTMLElement>('[data-action="deactivate"]')!.click()
    await flushPromises()
    expect(toasts()).toEqual([{ type: 'error', message: 'Gagal mengubah status.' }])
    expect(q('p.text-red-700[role="alert"]')).toBeNull()
    expect(w.text()).toContain('Form 5')
  })

  it('Hapus lewat ConfirmDialog', async () => {
    mount(FormDigitalKelolaView, { global: { plugins: [router()], stubs: { FormDigitalEditorDialog: true, FormDigitalTargetDialog: true } }, attachTo: document.body })
    await flushPromises()

    expect(await aksi('form-digital-actions-6')).toEqual(['edit', 'activate', 'respons', 'target', 'delete'])
    q<HTMLElement>('[data-action="delete"]')!.click()
    await flushPromises()
    expect(s.svc.hapus).not.toHaveBeenCalled()
    const tombol = semua('button').find((b) => b.textContent?.trim() === 'Hapus')
    tombol!.click()
    await flushPromises()
    expect(s.svc.hapus).toHaveBeenCalledWith(6)
  })
})

describe('FormDigitalEditorDialog', () => {
  it('tambah, urutkan, hapus pertanyaan lalu kirim payload', async () => {
    s.svc.buat.mockResolvedValue({})
    const w = mount(FormDigitalEditorDialog, { props: { open: false, idForm: null }, attachTo: document.body })
    await w.setProps({ open: true })
    await flushPromises()

    const isi = (sel: string, v: string) => {
      const el = q<HTMLInputElement>(sel)!
      el.value = v
      el.dispatchEvent(new Event('input'))
    }
    isi('[data-testid="form-digital-editor-form"] input[name="judul_form"]', 'Survei')
    isi('[data-testid="form-digital-q-0"] input', 'Pertama')
    q<HTMLButtonElement>('[data-testid="form-digital-tambah-q"]')!.click()
    await flushPromises()
    isi('[data-testid="form-digital-q-1"] input', 'Kedua')
    q<HTMLButtonElement>('[data-testid="form-digital-q-1"] [data-q-aksi="naik"]')!.click()
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="form-digital-tambah-q"]')!.click()
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="form-digital-q-2"] [data-q-aksi="hapus"]')!.click()
    await flushPromises()

    q<HTMLButtonElement>('[data-testid="form-digital-simpan"]')!.click()
    await flushPromises()

    const input = s.svc.buat.mock.calls[0]?.[0]
    expect(input.judul_form).toBe('Survei')
    expect(input.form.map((p: { label: string }) => p.label)).toEqual(['Kedua', 'Pertama'])
    expect(w.emitted('saved')).toHaveLength(1)
  })

  it('form terkunci: pertanyaan baca-saja tanpa tombol tambah/urut', async () => {
    const detail: FormDetail = {
      ...baris(5),
      form: { versi: 1, pertanyaan: [{ id: 'q1', tipe: 'teks', label: 'Nama', wajib: true }] },
      target: { unit_satker: ['0'], pegawai: [], kecuali: [], label_pegawai: {} },
    }
    s.svc.detail.mockResolvedValue(detail)
    const w = mount(FormDigitalEditorDialog, { props: { open: false, idForm: 5 }, attachTo: document.body })
    await w.setProps({ open: true })
    await flushPromises()

    expect(q('[data-testid="form-digital-terkunci"]')).not.toBeNull()
    expect(q('[data-testid="form-digital-tambah-q"]')).toBeNull()
    expect(q('[data-q-aksi="naik"]')).toBeNull()
    expect(q<HTMLInputElement>('[data-testid="form-digital-q-0"] input')!.disabled).toBe(true)
  })
})

describe('FormDigitalResponsView', () => {
  it('kolom dari skema dan jawaban dirender sebagai teks', async () => {
    s.svc.respons.mockResolvedValue({
      kolom: [
        { id: 'nama', label: 'Nama', tipe: 'teks' },
        { id: 'bukti', label: 'Bukti', tipe: 'berkas' },
      ],
      items: [{ id: 9, nip: '1', nama: 'Ani', unit: 'U', satker: 'S', jawaban: { nama: '<img src=x>', bukti: 'b.pdf' }, berkas: ['bukti'], diisi_at: '2026-11-11 08:00:00' }],
      total: 1,
      page: 1,
      per_page: 20,
    })
    mount(FormDigitalResponsView, { props: { idForm: 7 }, global: { plugins: [router()] }, attachTo: document.body })
    await flushPromises()

    expect(semua('[data-testid^="form-digital-kolom-"]').map((e) => e.textContent?.trim())).toEqual(['Nama', 'Bukti'])
    expect(q('[data-testid="form-digital-respons-9"] img')).toBeNull()
    expect(q('[data-testid="form-digital-respons-9"]')!.textContent).toContain('<img src=x>')
    expect(q('[data-testid="form-digital-berkas-9-bukti"]')).not.toBeNull()
  })
})

describe('Form digital — kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  const stubs = { FormDigitalEditorDialog: true, FormDigitalTargetDialog: true }
  const kosong = { items: [], total: 0, page: 1, per_page: 20 }

  it('Kelola: render pertama & selama daftar tertunda tanpa teks kosong; sesudah respons kosong tampil (CR-267)', async () => {
    let selesai!: (v: unknown) => void
    s.svc.daftar.mockReturnValue(new Promise((r) => (selesai = r)))
    const w = mount(FormDigitalKelolaView, { global: { plugins: [router()], stubs }, attachTo: document.body })
    expect(w.text()).not.toContain('Belum ada form digital yang cocok.')
    await flushPromises()
    expect(w.text()).not.toContain('Belum ada form digital yang cocok.')
    selesai(kosong)
    await flushPromises()
    expect(w.text()).toContain('Belum ada form digital yang cocok.')
  })

  it('Kelola: galat muat tanpa teks kosong (CR-267)', async () => {
    s.svc.daftar.mockRejectedValue(new Error('x'))
    const w = mount(FormDigitalKelolaView, { global: { plugins: [router()], stubs }, attachTo: document.body })
    await flushPromises()
    expect(w.text()).not.toContain('Belum ada form digital yang cocok.')
  })

  it('Respons: render pertama & selama daftar tertunda tanpa teks kosong; sesudah respons kosong tampil (CR-267)', async () => {
    let selesai!: (v: unknown) => void
    s.svc.respons.mockReturnValue(new Promise((r) => (selesai = r)))
    const w = mount(FormDigitalResponsView, { props: { idForm: 7 }, global: { plugins: [router()] }, attachTo: document.body })
    expect(w.text()).not.toContain('Belum ada jawaban.')
    await flushPromises()
    expect(w.text()).not.toContain('Belum ada jawaban.')
    selesai({ ...kosong, kolom: [] })
    await flushPromises()
    expect(w.text()).toContain('Belum ada jawaban.')
  })

  it('Respons: galat muat tanpa teks kosong (CR-267)', async () => {
    s.svc.respons.mockRejectedValue(new Error('x'))
    const w = mount(FormDigitalResponsView, { props: { idForm: 7 }, global: { plugins: [router()] }, attachTo: document.body })
    await flushPromises()
    expect(w.text()).not.toContain('Belum ada jawaban.')
  })

  it('Target: dialog dibuka & daftar tertunda tanpa teks kosong; sesudah respons kosong tampil (CR-267)', async () => {
    let selesai!: (v: unknown) => void
    s.svc.target.mockReturnValue(new Promise((r) => (selesai = r)))
    const w = mount(FormDigitalTargetDialog, { props: { row: null }, attachTo: document.body })
    await w.setProps({ row: baris(5) })
    expect(document.body.textContent).not.toContain('Tidak ada penerima.')
    await flushPromises()
    expect(document.body.textContent).not.toContain('Tidak ada penerima.')
    selesai(kosong)
    await flushPromises()
    expect(document.body.textContent).toContain('Tidak ada penerima.')
    w.unmount()
  })

  it('Target: jumlah pengisi memakai angka terbaru dari respons, bukan baris daftar yang sudah lama (CR-389)', async () => {
    s.svc.target.mockResolvedValue({ ...kosong, jumlah_target: 4, sudah_mengisi: 2 })
    const w = mount(FormDigitalTargetDialog, { props: { row: null }, attachTo: document.body })
    await w.setProps({ row: baris(5) })
    await flushPromises()
    expect(document.body.textContent).toContain('2 dari 4')
    w.unmount()
  })

  it('Target: galat muat tanpa teks kosong (CR-267)', async () => {
    s.svc.target.mockRejectedValue(new Error('x'))
    const w = mount(FormDigitalTargetDialog, { props: { row: null }, attachTo: document.body })
    await w.setProps({ row: baris(5) })
    await flushPromises()
    expect(document.body.textContent).not.toContain('Tidak ada penerima.')
    w.unmount()
  })
})

describe('FormDigitalKelolaView — CR-323 (audit #13)', () => {
  it('mengetik 10 huruf di Cari → satu request daftar sesudah jeda 300 ms (dulu satu per ketikan)', async () => {
    const w = mount(FormDigitalKelolaView, { global: { plugins: [router()], stubs: { FormDigitalEditorDialog: true, FormDigitalTargetDialog: true } }, attachTo: document.body })
    await flushPromises()
    s.svc.daftar.mockClear()
    const kotak = w.get('input[aria-label="Cari judul form"], [aria-label="Cari judul form"] input')
    let teks = ''
    for (const huruf of 'survei pkl'.split('')) {
      teks += huruf
      await kotak.setValue(teks)
    }
    await flushPromises()
    expect(s.svc.daftar).not.toHaveBeenCalled()
    await new Promise((r) => setTimeout(r, 350))
    await flushPromises()
    expect(s.svc.daftar).toHaveBeenCalledTimes(1)
    expect(s.svc.daftar).toHaveBeenCalledWith(expect.objectContaining({ page: 1, q: 'survei pkl' }))
    w.unmount()
  })
})

describe('CR-396', () => {
  it('O-76: Petunjuk yang ditolak server ditandai di bawah isiannya dan hilang setelah diubah', async () => {
    const pesan = 'Bantuan maksimal 500 karakter, teks polos.'
    s.svc.buat.mockRejectedValue({ status: 422, message: 'Periksa kembali isian yang ditandai.', errors: { 'form.pertanyaan.0.bantuan': [pesan] }, isNetworkError: false, original: new Error('x') })
    const w = mount(FormDigitalEditorDialog, { props: { open: false, idForm: null }, attachTo: document.body })
    await w.setProps({ open: true })
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="form-digital-simpan"]')!.click()
    await flushPromises()
    const petunjuk = () => w.findAllComponents(UiTextField).find((c) => c.props('label') === 'Petunjuk (opsional)')!
    expect(petunjuk().props('helpText')).toBe(pesan)
    expect(petunjuk().props('state')).toBe('error')
    petunjuk().vm.$emit('update:modelValue', 'singkat')
    await flushPromises()
    expect(petunjuk().props('state')).toBe('default')
    w.unmount()
  })

  it('O-80: jawaban saringan sebelumnya yang datang terlambat diabaikan', async () => {
    const lepas: ((v: unknown) => void)[] = []
    s.svc.target.mockImplementation(() => new Promise((r) => lepas.push(r)))
    const hasil = (nama: string) => ({ items: [{ nip: nama, nama, unit: 'U', satker: 'S', sudah: false }], total: 1, page: 1, per_page: 20, jumlah_target: 1, sudah_mengisi: 0 })
    const w = mount(FormDigitalTargetDialog, { props: { row: null }, attachTo: document.body })
    await w.setProps({ row: baris(5) })
    await flushPromises()
    w.findComponent(UiSelect).vm.$emit('update:modelValue', 'sudah')
    await flushPromises()
    expect(lepas).toHaveLength(2)
    lepas[1]!(hasil('Pegawai Baru'))
    await flushPromises()
    lepas[0]!(hasil('Pegawai Lama'))
    await flushPromises()
    expect(document.body.textContent).toContain('Pegawai Baru')
    expect(document.body.textContent).not.toContain('Pegawai Lama')
    w.unmount()
  })
})
