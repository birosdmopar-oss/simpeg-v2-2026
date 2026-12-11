/**
 * UiPencarianServer (CR-234, audit C Arsip B1–B4): kotak cari V5 berikon selebar wadah, status petunjuk/memuat/tidak
 * ditemukan/galat (role status + aria-describedby), hasil server tanpa saring ulang, keyboard ↓/Enter/Esc memilih lewat
 * indeks, jawaban usang diabaikan, mode kosongkan-setelah-pilih.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import UiPencarianServer, { type SaranServer } from '../UiPencarianServer.vue'

beforeEach(() => vi.useFakeTimers())
afterEach(() => {
  vi.useRealTimers()
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

const HASIL: SaranServer[] = [
  { value: '1', label: '0001 — Budi Contoh' },
  { value: '2', label: '0002 — Sinta Contoh' },
]

function pasang(props: Record<string, unknown> = {}, cari = vi.fn(async (): Promise<SaranServer[]> => HASIL)) {
  const w = mount(UiPencarianServer, { props: { cari, label: 'Pegawai', ...props }, attachTo: document.body })
  return { w, cari, input: w.get('input[role="combobox"]'), status: () => w.get('[role="status"]') }
}

async function ketik(input: ReturnType<typeof pasang>['input'], nilai: string, tunggu = 301): Promise<void> {
  await input.setValue(nilai)
  await vi.advanceTimersByTimeAsync(tunggu)
  await flushPromises()
}

const opsi = () => [...document.body.querySelectorAll<HTMLElement>('[role="listbox"] [role="option"]')]

describe('UiPencarianServer', () => {
  it('B1: kotak bergaya V5 selebar wadah dengan ikon cari dan label tersambung (sr-only bawaan)', () => {
    const { w, input } = pasang()
    expect(input.classes()).toEqual(expect.arrayContaining(['w-full', 'pl-10', 'border', 'rounded-v5-md']))
    expect(w.find('svg').exists()).toBe(true)
    const label = w.get('label')
    expect(label.attributes('for')).toBe(input.attributes('id'))
    expect(label.classes()).toContain('sr-only')
    expect(input.attributes('placeholder')).toBe('Cari NIP atau nama pegawai (min. 3 huruf)')
  })

  it('label terlihat + wajib bila diminta', () => {
    const { w } = pasang({ labelTerlihat: true, required: true })
    expect(w.get('label').classes()).not.toContain('sr-only')
    expect(w.get('label').text()).toContain('*')
    expect(w.get('input').attributes('aria-required')).toBe('true')
  })

  it('B2: < 3 huruf → petunjuk (status dirujuk aria-describedby), tanpa memanggil server', async () => {
    const { input, status, cari } = pasang()
    expect(status().text()).toBe('')
    expect(input.attributes('aria-describedby')).toBeUndefined()
    await ketik(input, 'bu', 400)
    expect(cari).not.toHaveBeenCalled()
    expect(status().text()).toBe('Ketik minimal 3 huruf.')
    expect(input.attributes('aria-describedby')).toBe(status().attributes('id'))
  })

  it('B2: memuat selama jeda + permintaan, lalu "tidak ditemukan" bila hasil kosong', async () => {
    let lepas: (v: SaranServer[]) => void = () => {}
    const cari = vi.fn(() => new Promise<SaranServer[]>((r) => (lepas = r)))
    const { input, status } = pasang({ teksKosong: 'Pegawai tidak ditemukan.' }, cari)
    await input.setValue('budi')
    expect(status().text()).toBe('Mencari...')
    await vi.advanceTimersByTimeAsync(301)
    expect(cari).toHaveBeenCalledWith('budi')
    expect(status().text()).toBe('Mencari...')
    lepas([])
    await flushPromises()
    expect(status().text()).toBe('Pegawai tidak ditemukan.')
    expect(opsi()).toHaveLength(0)
  })

  it('B2: galat server → pesan galat berwarna galat, tanpa saran', async () => {
    const { input, status } = pasang({}, vi.fn(async () => Promise.reject(new Error('x'))))
    await ketik(input, 'budi')
    expect(status().text()).toBe('Pencarian gagal. Coba lagi.')
    expect(status().classes()).toContain('text-v5-error-strong')
    expect(opsi()).toHaveLength(0)
  })

  it('B3: hasil server tampil apa adanya walau label tidak memuat ketikan', async () => {
    const { input } = pasang({}, vi.fn(async () => [{ value: '9', label: '0009 — Nama Lain' }]))
    await ketik(input, 'nip-lama-123')
    expect(opsi().map((o) => o.textContent?.trim())).toEqual(['0009 — Nama Lain'])
    expect(input.attributes('aria-expanded')).toBe('true')
  })

  it('B4 keyboard: ↓ memilih aktif (aria-activedescendant), Enter memancarkan pilih(value, label) sekali', async () => {
    const { w, input, status } = pasang()
    await ketik(input, 'contoh')
    await input.trigger('keydown', { key: 'ArrowDown' })
    await input.trigger('keydown', { key: 'ArrowDown' })
    expect(input.attributes('aria-activedescendant')).toBe(opsi()[1]!.id)
    await input.trigger('keydown', { key: 'Enter' })
    await flushPromises()
    expect(w.emitted('pilih')).toEqual([['2', '0002 — Sinta Contoh']])
    expect((input.element as HTMLInputElement).value).toBe('0002 — Sinta Contoh')
    expect(status().text()).toBe('')
    expect(opsi()).toHaveLength(0)
  })

  it('Esc menutup daftar tanpa memilih; klik saran memilih', async () => {
    const { w, input } = pasang()
    await ketik(input, 'contoh')
    await input.trigger('keydown', { key: 'Escape' })
    await flushPromises()
    expect(opsi()).toHaveLength(0)
    expect(w.emitted('pilih')).toBeUndefined()
    await ketik(input, 'contoh2')
    opsi()[0]!.click()
    await flushPromises()
    expect(w.emitted('pilih')).toEqual([['1', '0001 — Budi Contoh']])
  })

  it('teks persis label saran (ditempel) memilih sekali; kosongkanSetelahPilih mengosongkan kotak', async () => {
    const { w, input } = pasang({ kosongkanSetelahPilih: true })
    await ketik(input, 'contoh')
    await input.setValue('0001 — Budi Contoh')
    await flushPromises()
    expect(w.emitted('pilih')).toEqual([['1', '0001 — Budi Contoh']])
    expect((input.element as HTMLInputElement).value).toBe('')
  })

  it('mengetik memancarkan ubah; jawaban usang diabaikan', async () => {
    const lepas: ((v: SaranServer[]) => void)[] = []
    const cari = vi.fn(() => new Promise<SaranServer[]>((r) => lepas.push(r)))
    const { w, input } = pasang({}, cari)
    await ketik(input, 'bud')
    await ketik(input, 'budi')
    expect(w.emitted('ubah')).toHaveLength(2)
    lepas[1]!([HASIL[1]!])
    lepas[0]!([HASIL[0]!])
    await flushPromises()
    expect(opsi().map((o) => o.textContent?.trim())).toEqual(['0002 — Sinta Contoh'])
  })

  it('nonaktif: kotak disabled, tidak mencari', async () => {
    const { input, cari } = pasang({ disabled: true })
    expect(input.attributes('disabled')).toBeDefined()
    expect(cari).not.toHaveBeenCalled()
  })
})

describe('UiPencarianServer — R1 (CR-234)', () => {
  it('C1: label kembar → klik saran kedua memilih value saran kedua (indeks menang atas label-persis)', async () => {
    const kembar = [
      { value: 'A', label: '0001 — Budi' },
      { value: 'B', label: '0001 — Budi' },
    ]
    const { w, input } = pasang({}, vi.fn(async () => kembar))
    await ketik(input, 'budi')
    opsi()[1]!.click()
    await flushPromises()
    expect(w.emitted('pilih')).toEqual([['B', '0001 — Budi']])
  })

  it('C1: keyboard ↓↓ Enter pada label kembar memilih yang kedua, sekali', async () => {
    const kembar = [
      { value: 'A', label: 'Sama' },
      { value: 'B', label: 'Sama' },
    ]
    const { w, input } = pasang({}, vi.fn(async () => kembar))
    await ketik(input, 'sam')
    await input.trigger('keydown', { key: 'ArrowDown' })
    await input.trigger('keydown', { key: 'ArrowDown' })
    await input.trigger('keydown', { key: 'Enter' })
    await flushPromises()
    expect(w.emitted('pilih')).toEqual([['B', 'Sama']])
  })

  it('C2: jawaban permintaan lama yang datang saat jeda ketikan baru tidak menimpa status "Mencari..."', async () => {
    const lepas: ((v: SaranServer[]) => void)[] = []
    const cari = vi.fn(() => new Promise<SaranServer[]>((r) => lepas.push(r)))
    const { input, status } = pasang({}, cari)
    await ketik(input, 'bud')
    await input.setValue('budi')
    expect(status().text()).toBe('Mencari...')
    lepas[0]!([])
    await flushPromises()
    expect(status().text()).toBe('Mencari...')
    expect(opsi()).toHaveLength(0)
  })

  it('CR-260: keterangan tampil sebagai baris kedua option (ikut nama aksesibel) dan ↓/Enter tetap memilih value', async () => {
    const cari = vi.fn(async (): Promise<SaranServer[]> => [
      { value: '1', label: 'Budi Contoh', keterangan: 'Analis SDM · Biro Contoh' },
      { value: '2', label: 'Sinta Contoh' },
    ])
    const { w, input } = pasang({}, cari)
    await ketik(input, 'contoh')
    const [pertama, kedua] = opsi()
    expect(pertama!.textContent).toContain('Budi Contoh')
    expect(pertama!.querySelector('[data-testid="ui-combobox-keterangan"]')?.textContent).toBe('Analis SDM · Biro Contoh')
    expect(kedua!.querySelector('[data-testid="ui-combobox-keterangan"]')).toBeNull()
    expect(kedua!.textContent?.trim()).toBe('Sinta Contoh')
    await input.trigger('keydown', { key: 'ArrowDown' })
    expect(input.attributes('aria-activedescendant')).toBe(pertama!.id)
    await input.trigger('keydown', { key: 'Enter' })
    expect(w.emitted('pilih')?.[0]).toEqual(['1', 'Budi Contoh'])
    expect((input.element as HTMLInputElement).value).toBe('Budi Contoh')
  })

  it('C9: nonaktif → status dikosongkan', async () => {
    const { w, input, status } = pasang()
    await input.setValue('bu')
    expect(status().text()).toBe('Ketik minimal 3 huruf.')
    await w.setProps({ disabled: true })
    expect(status().text()).toBe('')
  })

  it('kosongkan() dari luar mengosongkan kotak, saran, dan status tanpa memasang ulang (input sama)', async () => {
    const { w, input, status } = pasang()
    await ketik(input, 'contoh')
    const el = input.element
    ;(w.vm as unknown as { kosongkan: () => void }).kosongkan()
    await flushPromises()
    expect(w.get('input').element).toBe(el)
    expect((el as HTMLInputElement).value).toBe('')
    expect(status().text()).toBe('')
    expect(opsi()).toHaveLength(0)
  })

  describe('CR-262: tetapDiBawah menggulir wadah agar hingga 6 hasil terlihat', () => {
    const DELAPAN: SaranServer[] = Array.from({ length: 8 }, (_, i) => ({ value: String(i), label: `000${i} — Contoh ${i}`, keterangan: 'Analis · Biro' }))

    /** Wadah gulir 0–600 px; kotak di 400–438; tiap opsi 50 px; panel = daftar + 10 px. */
    function pasangDiWadah(props: Record<string, unknown>, reduce = false, tinggiKonten = 2000) {
      const wadah = document.createElement('div')
      wadah.style.overflowY = 'auto'
      Object.defineProperty(wadah, 'scrollHeight', { value: tinggiKonten })
      Object.defineProperty(wadah, 'clientHeight', { value: 600 })
      const scrollBy = vi.fn()
      wadah.scrollBy = scrollBy as unknown as typeof wadah.scrollBy
      document.body.appendChild(wadah)
      const rect = (top: number, height: number) => ({ top, bottom: top + height, height, left: 0, right: 300, width: 300, x: 0, y: top, toJSON: () => ({}) }) as DOMRect
      vi.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockImplementation(function (this: HTMLElement) {
        if (this === wadah) return rect(0, 600)
        if (this.tagName === 'INPUT') return rect(400, 38)
        if (this.getAttribute('role') === 'option') return rect(0, 50)
        if (this.getAttribute('role') === 'listbox') return rect(0, 160)
        if (this.dataset.testid === 'ui-combobox-panel') return rect(0, 170)
        return rect(0, 0)
      })
      vi.stubGlobal('matchMedia', vi.fn(() => ({ matches: reduce })))
      const cari = vi.fn(async (): Promise<SaranServer[]> => DELAPAN)
      const w = mount(UiPencarianServer, { props: { cari, label: 'Pegawai', ...props }, attachTo: wadah })
      return { w, wadah, scrollBy, input: w.get('input[role="combobox"]') }
    }

    afterEach(() => {
      vi.restoreAllMocks()
      vi.unstubAllGlobals()
    })

    it('menggulir halus sebanyak kekurangan ruang untuk 6 hasil (bukan 8)', async () => {
      const { scrollBy, input } = pasangDiWadah({ tetapDiBawah: true })
      await ketik(input, 'contoh')
      await vi.advanceTimersByTimeAsync(20)
      expect(opsi()).toHaveLength(8)
      // perlu = 438 + 4 + 10 + 6×50 = 752; batas = 600 − 8 → geser 160 (≤ 400 − 8 agar kotak tetap terlihat).
      expect(scrollBy).toHaveBeenCalledTimes(1)
      expect(scrollBy).toHaveBeenCalledWith({ top: 160, behavior: 'smooth' })
    })

    it('prefers-reduced-motion → gulir langsung (auto)', async () => {
      const { scrollBy, input } = pasangDiWadah({ tetapDiBawah: true }, true)
      await ketik(input, 'contoh')
      await vi.advanceTimersByTimeAsync(20)
      expect(scrollBy).toHaveBeenCalledWith({ top: 160, behavior: 'auto' })
    })

    it('ruang gulir kurang (kotak dekat akhir halaman) → padding-bottom sementara, dilepas saat daftar tertutup', async () => {
      const { scrollBy, wadah, input } = pasangDiWadah({ tetapDiBawah: true }, false, 700)
      wadah.style.paddingBottom = '4px'
      await ketik(input, 'contoh')
      await vi.advanceTimersByTimeAsync(20)
      // sisa gulir = 700 − 600 − 0 = 100 → tambah 60 px di atas padding 4 px.
      expect(wadah.style.paddingBottom).toBe('64px')
      expect(scrollBy).toHaveBeenCalledWith({ top: 160, behavior: 'smooth' })
      await input.trigger('keydown', { key: 'ArrowDown' })
      await input.trigger('keydown', { key: 'Enter' })
      await flushPromises()
      expect(wadah.style.paddingBottom).toBe('4px')
    })

    it('tanpa tetapDiBawah tidak menggulir (perilaku lama)', async () => {
      const { scrollBy, input } = pasangDiWadah({})
      await ketik(input, 'contoh')
      await vi.advanceTimersByTimeAsync(20)
      expect(opsi()).toHaveLength(8)
      expect(scrollBy).not.toHaveBeenCalled()
    })
  })
})
