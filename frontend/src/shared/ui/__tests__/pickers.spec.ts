/**
 * UiDatePicker / UiTimePicker / UiMonthPicker lewat UiTextField (AGENTS.md bagian 3, CR-060) — interaksi pengguna
 * nyata: ketik manual, buka popup, pilih lewat klik dan keyboard, min/max, ARIA, dan BUKAN input native bawaan browser.
 * Popup dirender di portal <body>.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, ref } from 'vue'

import UiDatePicker from '../UiDatePicker.vue'
import UiMonthPicker from '../UiMonthPicker.vue'
import UiTextField from '../UiTextField.vue'
import UiTimePicker from '../UiTimePicker.vue'

afterEach(() => {
  document.body.innerHTML = ''
  vi.useRealTimers()
})
enableAutoUnmount(afterEach)

const q = <E extends Element = HTMLElement>(sel: string) => document.body.querySelector<E>(sel)
const qa = (sel: string) => [...document.body.querySelectorAll<HTMLElement>(sel)]

/** Pembungkus dengan v-model supaya nilai berubah sungguhan (seperti di form). */
function mountField(type: 'date' | 'time' | 'month', initial = '', extra: Record<string, unknown> = {}) {
  const Host = defineComponent({
    setup() {
      const value = ref(initial)
      return { value }
    },
    render() {
      return h('div', [
        h(UiTextField, { label: 'Uji', type, name: 'uji', modelValue: this.value, 'onUpdate:modelValue': (v: string) => (this.value = v), ...extra }),
        h('output', { 'data-testid': 'nilai' }, this.value),
      ])
    },
  })
  return mount(Host, { attachTo: document.body })
}

const nilai = () => q('[data-testid="nilai"]')?.textContent ?? ''

async function ketik(el: HTMLInputElement, text: string): Promise<void> {
  el.value = text
  el.dispatchEvent(new Event('input', { bubbles: true }))
  await flushPromises()
}

async function key(el: Element, k: string, init: KeyboardEventInit = {}): Promise<void> {
  el.dispatchEvent(new KeyboardEvent('keydown', { key: k, bubbles: true, cancelable: true, ...init }))
  await flushPromises()
}

describe('bukan input native bawaan browser', () => {
  it.each(['date', 'time', 'month'] as const)('type="%s" dirender sebagai kolom teks custom + tombol popup (tanpa input type date/time/month)', (type) => {
    mountField(type)
    expect(document.body.querySelector('input[type="date"], input[type="time"], input[type="month"]')).toBeNull()
    const input = q<HTMLInputElement>('input[name="uji"]')
    expect(input?.type).toBe('text')
    expect(input?.getAttribute('aria-haspopup')).toBe('dialog')
    expect(q(`[data-testid="ui-${type}-toggle"]`)).not.toBeNull()
  })
})

describe('UiDatePicker — masker ketik dd/mm/yyyy (CR-212)', () => {
  /** Seperti browser: `beforeinput` (bisa dibatalkan komponen) lalu, bila tidak dibatalkan, perubahan bawaan + `input`. */
  async function aksiKeyboard(el: HTMLInputElement, inputType: string, data: string | null, bawaan: () => void): Promise<void> {
    const ev = new InputEvent('beforeinput', { data, inputType, bubbles: true, cancelable: true })
    el.dispatchEvent(ev)
    if (!ev.defaultPrevented) {
      bawaan()
      el.dispatchEvent(new InputEvent('input', { data, inputType, bubbles: true }))
    }
    await flushPromises()
  }

  /** Ketik satu per satu seperti keyboard. */
  async function ketikHuruf(el: HTMLInputElement, teks: string): Promise<void> {
    for (const ch of teks) {
      const pos = el.selectionStart ?? el.value.length
      await aksiKeyboard(el, 'insertText', ch, () => el.setRangeText(ch, pos, el.selectionEnd ?? pos, 'end'))
    }
  }

  async function backspace(el: HTMLInputElement): Promise<void> {
    const pos = el.selectionStart ?? el.value.length
    await aksiKeyboard(el, 'deleteContentBackward', null, () => el.setRangeText('', Math.max(0, pos - 1), pos, 'end'))
  }

  async function hapusMaju(el: HTMLInputElement): Promise<void> {
    const pos = el.selectionStart ?? el.value.length
    await aksiKeyboard(el, 'deleteContentForward', null, () => el.setRangeText('', pos, pos + 1, 'start'))
  }

  async function tempel(el: HTMLInputElement, teks: string): Promise<void> {
    el.value = teks
    el.dispatchEvent(new InputEvent('input', { inputType: 'insertFromPaste', bubbles: true }))
    await flushPromises()
  }

  const kolom = () => q<HTMLInputElement>('input[name="uji"]') as HTMLInputElement

  it('mengetik 23 → "23/", lalu bulan → "23/12/", lalu tahun → nilai model YYYY-MM-DD', async () => {
    mountField('date')
    kolom().focus()
    await ketikHuruf(kolom(), '23')
    expect(kolom().value).toBe('23/')
    expect(nilai()).toBe('')
    await ketikHuruf(kolom(), '12')
    expect(kolom().value).toBe('23/12/')
    await ketikHuruf(kolom(), '2026')
    expect(kolom().value).toBe('23/12/2026')
    expect(nilai()).toBe('2026-12-23')
    await ketikHuruf(kolom(), '9')
    expect(kolom().value).toBe('23/12/2026') // digit ke-9 dibuang
  })

  it('Backspace wajar: tidak memantulkan garis miring otomatis', async () => {
    mountField('date')
    kolom().focus()
    await ketikHuruf(kolom(), '231')
    expect(kolom().value).toBe('23/1')
    await backspace(kolom())
    expect(kolom().value).toBe('23/')
    await backspace(kolom())
    expect(kolom().value).toBe('23')
    await backspace(kolom())
    expect(kolom().value).toBe('2')
  })

  it('pemisah diketik menutup segmen dengan nol depan: 2/3/2026 → 02/03/2026', async () => {
    mountField('date')
    kolom().focus()
    await ketikHuruf(kolom(), '2/3/2026')
    expect(kolom().value).toBe('02/03/2026')
    expect(nilai()).toBe('2026-03-02')
  })

  it.each([
    ['23/12/2026', '23/12/2026'],
    ['2026-12-23', '23/12/2026'],
    ['23-12-2026', '23/12/2026'],
    ['23122026', '23/12/2026'],
  ])('tempel %s dikenali → tampil %s, nilai 2026-12-23', async (teks, tampil) => {
    mountField('date')
    await tempel(kolom(), teks)
    expect(kolom().value).toBe(tampil)
    expect(nilai()).toBe('2026-12-23')
  })

  it('tanggal tidak sah (31/02) → galat inline langsung, nilai model tidak menyimpan tanggal salah', async () => {
    mountField('date', '2026-02-10')
    kolom().focus()
    kolom().value = ''
    await ketikHuruf(kolom(), '31022026')
    expect(kolom().value).toBe('31/02/2026')
    expect(nilai()).toBe('')
    expect(q('[role="alert"]')?.textContent).toContain('Format tanggal tidak valid')
    expect(kolom().getAttribute('aria-invalid')).toBe('true')
    await backspace(kolom())
    await ketikHuruf(kolom(), '5')
    expect(nilai()).toBe('')
    kolom().setSelectionRange(0, 10)
    await tempel(kolom(), '28/02/2026')
    expect(nilai()).toBe('2026-02-28')
    expect(q('[role="alert"]')).toBeNull()
  })

  it('R1 (putusan Horii): 31/02 teks tetap sesudah blur, model kosong; galat picker didahulukan atas help/galat pemanggil', async () => {
    mountField('date', '2026-02-10', { helpText: 'Tanggal terbit wajib diisi.', state: 'error' })
    kolom().focus()
    kolom().setSelectionRange(0, 10)
    await ketikHuruf(kolom(), '31022026')
    kolom().dispatchEvent(new Event('blur'))
    await flushPromises()
    expect(kolom().value).toBe('31/02/2026')
    expect(nilai()).toBe('')
    expect(q('[role="alert"]')?.textContent).toContain('Format tanggal tidak valid')
    expect(q('[role="alert"]')?.textContent).not.toContain('wajib diisi')
  })

  describe('R1 review T1/S1: edit di tengah tanggal lengkap tidak meluberkan digit antar-segmen', () => {
    async function siap(awal = '2026-12-23') {
      const w = mountField('date', awal)
      kolom().focus()
      return w
    }
    const kursor = (n: number) => kolom().setSelectionRange(n, n)

    it('Backspace sesudah "3": teks 2/12/2026, model TIDAK berubah, tanpa galat; ketik 5 → 25/12/2026', async () => {
      await siap()
      kursor(2)
      await backspace(kolom())
      expect(kolom().value).toBe('2/12/2026')
      expect(kolom().selectionStart).toBe(1)
      expect(nilai()).toBe('2026-12-23')
      expect(q('[role="alert"]')).toBeNull()
      await ketikHuruf(kolom(), '5')
      expect(kolom().value).toBe('25/12/2026')
      expect(nilai()).toBe('2026-12-25')
    })

    it.each([
      [0, '9', '93/12/2026', 1],
      [1, '5', '25/12/2026', 3],
      [3, '0', '23/02/2026', 4],
      [4, '1', '23/11/2026', 6],
      [6, '1', '23/12/1026', 7],
      [9, '7', '23/12/2027', 10],
    ])('ketik di kursor %i (segmen penuh) menimpa: %s → %s', async (pos, ch, hasil, kursorBaru) => {
      await siap()
      kursor(pos)
      await ketikHuruf(kolom(), ch)
      expect(kolom().value).toBe(hasil)
      expect(kolom().selectionStart).toBe(kursorBaru)
    })

    it('timpa yang menghasilkan tanggal tidak sah (93/12, tahun 1026) → galat, model kosong, teks tetap', async () => {
      await siap()
      kursor(0)
      await ketikHuruf(kolom(), '9')
      expect(kolom().value).toBe('93/12/2026')
      expect(nilai()).toBe('')
      expect(q('[role="alert"]')?.textContent).toContain('Format tanggal tidak valid')
      kursor(0)
      await ketikHuruf(kolom(), '2')
      kursor(6)
      await ketikHuruf(kolom(), '1')
      expect(kolom().value).toBe('23/12/1026')
      expect(q('[role="alert"]')?.textContent).toContain('di luar rentang')
    })

    it('ganti bulan: pilih "12" lalu ketik 0, 1 → 23/01/2026 (tidak meluber ke tahun)', async () => {
      await siap()
      kolom().setSelectionRange(3, 5)
      await ketikHuruf(kolom(), '0')
      expect(kolom().value).toBe('23/0/2026')
      expect(nilai()).toBe('2026-12-23')
      await ketikHuruf(kolom(), '1')
      expect(kolom().value).toBe('23/01/2026')
      expect(nilai()).toBe('2026-01-23')
    })

    it('S1: Backspace sesudah "/" melompati "/" lalu menghapus digit; Delete sebelum "/" juga', async () => {
      const w = await siap()
      kursor(3)
      await backspace(kolom())
      expect(kolom().value).toBe('2/12/2026')
      expect(kolom().selectionStart).toBe(1)
      w.unmount()
      await siap()
      kursor(2)
      await hapusMaju(kolom())
      expect(kolom().value).toBe('23/2/2026')
      expect(kolom().selectionStart).toBe(3)
      kursor(5)
      await hapusMaju(kolom())
      expect(kolom().value).toBe('23/2/026')
    })

    it('tahun tak wajar (< 1900 tanpa min) ditolak: galat rentang, model kosong', async () => {
      mountField('date')
      kolom().focus()
      await ketikHuruf(kolom(), '01010202')
      expect(kolom().value).toBe('01/01/0202')
      expect(nilai()).toBe('')
      expect(q('[role="alert"]')?.textContent).toContain('di luar rentang')
    })

    it('blur dengan ketikan belum lengkap: tidak ditebak (2/12/2026 bukan 02/12), galat + model kosong, teks tetap', async () => {
      await siap()
      kursor(2)
      await backspace(kolom())
      kolom().dispatchEvent(new Event('blur'))
      await flushPromises()
      expect(kolom().value).toBe('2/12/2026')
      expect(nilai()).toBe('')
      expect(q('[role="alert"]')?.textContent).toContain('Format tanggal tidak valid')
    })
  })

  describe('R2 review ulang: jalur hapus/drop/IME, nilai dari luar, submit form, nilai server', () => {
    async function siap(awal = '2026-12-23', extra: Record<string, unknown> = {}) {
      const w = mountField('date', awal, extra)
      kolom().focus()
      return w
    }
    async function hapusJenis(el: HTMLInputElement, inputType: string, a: number, b = a): Promise<boolean> {
      el.setSelectionRange(a, b)
      const ev = new InputEvent('beforeinput', { inputType, bubbles: true, cancelable: true })
      el.dispatchEvent(ev)
      await flushPromises()
      return ev.defaultPrevented
    }

    it.each([
      ['deleteByCut', 3, 5, '23//2026'],
      ['deleteByDrag', 3, 5, '23//2026'],
      ['deleteWordBackward', 5, 5, '23//2026'],
      ['deleteWordBackward', 6, 6, '23//2026'],
      ['deleteWordForward', 3, 3, '23//2026'],
      ['deleteSoftLineBackward', 5, 5, '//2026'],
      ['deleteHardLineForward', 6, 6, '23/12/'],
    ])('%s (%i–%i) menghapus per segmen tanpa meluber → %s; model tetap', async (jenis, a, b, hasil) => {
      await siap()
      expect(await hapusJenis(kolom(), jenis, a, b)).toBe(true)
      expect(kolom().value).toBe(hasil)
      expect(nilai()).toBe('2026-12-23')
      expect(q('[role="alert"]')).toBeNull()
    })

    async function lepas(el: HTMLInputElement, pos: number, data: string): Promise<InputEvent> {
      el.setSelectionRange(pos, pos)
      const ev = new InputEvent('beforeinput', { inputType: 'insertFromDrop', bubbles: true, cancelable: true })
      Object.defineProperty(ev, 'dataTransfer', { value: { getData: () => data } })
      el.dispatchEvent(ev)
      await flushPromises()
      return ev
    }

    it('insertFromDrop ditangani per segmen seperti ketik (tidak meluber): tengah tahun menimpa, sesudah tahun penuh ditolak', async () => {
      await siap()
      expect((await lepas(kolom(), 10, '2')).defaultPrevented).toBe(true)
      expect(kolom().value).toBe('23/12/2026')
      expect(nilai()).toBe('2026-12-23')
      expect((await lepas(kolom(), 9, '7')).defaultPrevented).toBe(true)
      expect(kolom().value).toBe('23/12/2027')
      expect(nilai()).toBe('2027-12-23')
    })

    it('IME / isi otomatis (input tanpa beforeinput) yang meluberkan segmen tidak dimasker ulang: galat, model tetap', async () => {
      await siap()
      kolom().value = '23/12/20262'
      kolom().dispatchEvent(new InputEvent('input', { inputType: 'insertCompositionText', bubbles: true }))
      await flushPromises()
      expect(kolom().value).toBe('23/12/20262')
      expect(nilai()).toBe('2026-12-23')
      expect(q('[role="alert"]')?.textContent).toContain('Format tanggal tidak valid')
      kolom().value = '23/152/202'
      kolom().dispatchEvent(new InputEvent('input', { inputType: 'insertCompositionText', bubbles: true }))
      await flushPromises()
      expect(kolom().value).toBe('23/152/202')
      expect(nilai()).toBe('2026-12-23')
    })

    it('N1: nilai baru dari luar menggantikan teks tidak sah dan membersihkan galat lama', async () => {
      const w = await siap()
      kolom().setSelectionRange(0, 10)
      await ketikHuruf(kolom(), '31022026')
      expect(q('[role="alert"]')?.textContent).toContain('Format tanggal tidak valid')
      expect(nilai()).toBe('')
      ;(w.vm as unknown as { value: string }).value = '2026-01-05'
      await flushPromises()
      expect(kolom().value).toBe('05/01/2026')
      expect(q('[role="alert"]')).toBeNull()
    })

    it('Y1b: nilai server di luar 1900–2100 tidak dikosongkan hanya karena fokus lalu blur', async () => {
      await siap('1850-03-04')
      expect(kolom().value).toBe('04/03/1850')
      kolom().dispatchEvent(new Event('blur'))
      await flushPromises()
      expect(nilai()).toBe('1850-03-04')
      expect(q('[role="alert"]')).toBeNull()
    })

    it('batas tahun bawaan 1900–2100 (sama dengan skema Hari Libur): 31/12/2100 sah, 01/01/2101 ditolak', async () => {
      mountField('date')
      kolom().focus()
      await ketikHuruf(kolom(), '31122100')
      expect(nilai()).toBe('2100-12-31')
      kolom().setSelectionRange(0, 10)
      await ketikHuruf(kolom(), '01012101')
      expect(nilai()).toBe('')
      expect(q('[role="alert"]')?.textContent).toContain('di luar rentang')
    })
  })

  it('N2: form dengan tanggal OPSIONAL tidak tersimpan selama galat picker tampil; setelah diperbaiki tersimpan', async () => {
    const kirim = vi.fn()
    const Host = defineComponent({
      setup() {
        const tgl = ref('')
        return { tgl }
      },
      render() {
        return h('form', { novalidate: true, onSubmit: (e: Event) => (e.preventDefault(), kirim(this.tgl)) }, [
          h(UiTextField, { label: 'Tanggal Berakhir', type: 'date', name: 'akhir', modelValue: this.tgl, 'onUpdate:modelValue': (v: string) => (this.tgl = v) }),
          h('button', { type: 'submit' }, 'Simpan'),
        ])
      },
    })
    mount(Host, { attachTo: document.body })
    const el = q<HTMLInputElement>('input[name="akhir"]') as HTMLInputElement
    el.focus()
    await ketikHuruf(el, '31022026')
    const form = q<HTMLFormElement>('form') as HTMLFormElement
    form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
    await flushPromises()
    expect(kirim).not.toHaveBeenCalled()
    expect(document.activeElement).toBe(el)
    expect(q('[role="alert"]')?.textContent).toContain('Format tanggal tidak valid')

    el.setSelectionRange(0, 10)
    await ketikHuruf(el, '28022026')
    form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
    await flushPromises()
    expect(kirim).toHaveBeenCalledWith('2026-02-28')

    el.setSelectionRange(0, 10)
    await backspace(el)
    form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
    await flushPromises()
    expect(kirim).toHaveBeenLastCalledWith('')
  })

  it('R3: kalender terbuka + Simpan dengan draft tak lengkap → draft divalidasi dulu, submit diblok, nilai lama tidak lolos', async () => {
    const kirim = vi.fn()
    const Host = defineComponent({
      setup: () => ({ tgl: ref('2026-12-23') }),
      render() {
        return h('form', { novalidate: true, onSubmit: (e: Event) => (e.preventDefault(), kirim(this.tgl)) }, [
          h(UiTextField, { label: 'Tanggal', type: 'date', name: 'tgl', modelValue: this.tgl, 'onUpdate:modelValue': (v: string) => (this.tgl = v) }),
        ])
      },
    })
    mount(Host, { attachTo: document.body })
    const el = q<HTMLInputElement>('input[name="tgl"]') as HTMLInputElement
    el.focus()
    el.setSelectionRange(10, 10)
    await backspace(el)
    expect(el.value).toBe('23/12/202')
    q<HTMLButtonElement>('[data-testid="ui-date-toggle"]')?.click()
    await flushPromises()
    expect(q('[data-testid="ui-date-panel"]')).not.toBeNull()
    // Sinkron, tanpa menunggu tick: penjaga terpasang sejak mount.
    const ev = new Event('submit', { bubbles: true, cancelable: true })
    q<HTMLFormElement>('form')?.dispatchEvent(ev)
    expect(ev.defaultPrevented).toBe(true)
    expect(kirim).not.toHaveBeenCalled()
    await flushPromises()
    expect(q('[role="alert"]')?.textContent).toContain('Format tanggal tidak valid')
    expect(el.value).toBe('23/12/202')
  })

  it('R3: galat lalu submit di tick yang sama tetap diblok (penjaga tidak bergantung watch)', async () => {
    const kirim = vi.fn()
    const Host = defineComponent({
      setup: () => ({ tgl: ref('') }),
      render() {
        return h('form', { novalidate: true, onSubmit: (e: Event) => (e.preventDefault(), kirim()) }, [
          h(UiTextField, { label: 'Tanggal', type: 'date', name: 'tgl', modelValue: this.tgl, 'onUpdate:modelValue': (v: string) => (this.tgl = v) }),
        ])
      },
    })
    mount(Host, { attachTo: document.body })
    const el = q<HTMLInputElement>('input[name="tgl"]') as HTMLInputElement
    el.focus()
    for (const ch of '3102202') el.dispatchEvent(new InputEvent('beforeinput', { data: ch, inputType: 'insertText', bubbles: true, cancelable: true }))
    el.dispatchEvent(new InputEvent('beforeinput', { data: '6', inputType: 'insertText', bubbles: true, cancelable: true }))
    const ev = new Event('submit', { bubbles: true, cancelable: true })
    q<HTMLFormElement>('form')?.dispatchEvent(ev)
    expect(ev.defaultPrevented).toBe(true)
    expect(kirim).not.toHaveBeenCalled()
  })

  it('CR-214 (R-b): dua tanggal tidak sah dalam satu form → galat KEDUANYA tampil saat submit, fokus ke yang pertama', async () => {
    const kirim = vi.fn()
    const Host = defineComponent({
      setup: () => ({ a: ref(''), b: ref('') }),
      render() {
        return h('form', { novalidate: true, onSubmit: (e: Event) => (e.preventDefault(), kirim()) }, [
          h(UiTextField, { label: 'Mulai', type: 'date', name: 'a', modelValue: this.a, 'onUpdate:modelValue': (v: string) => (this.a = v) }),
          h(UiTextField, { label: 'Akhir', type: 'date', name: 'b', modelValue: this.b, 'onUpdate:modelValue': (v: string) => (this.b = v) }),
        ])
      },
    })
    mount(Host, { attachTo: document.body })
    const a = q<HTMLInputElement>('input[name="a"]') as HTMLInputElement
    const b = q<HTMLInputElement>('input[name="b"]') as HTMLInputElement
    a.focus()
    await ketikHuruf(a, '310220')
    b.focus()
    await ketikHuruf(b, '1501')
    // Kalender picker kedua masih terbuka: blur tidak meng-commit draftnya, jadi hanya penjaga submit-nya sendiri yang
    // memvalidasi — penjaga picker pertama tidak boleh menghentikan penjaga lain (R-b).
    qa('[data-testid="ui-date-toggle"]')[1]?.click()
    await flushPromises()
    expect(q('[data-testid="ui-date-panel"]')).not.toBeNull()
    const ev = new Event('submit', { bubbles: true, cancelable: true })
    q<HTMLFormElement>('form')?.dispatchEvent(ev)
    await flushPromises()
    expect(ev.defaultPrevented).toBe(true)
    expect(kirim).not.toHaveBeenCalled()
    expect(a.getAttribute('aria-invalid')).toBe('true')
    expect(b.getAttribute('aria-invalid')).toBe('true')
    expect(document.getElementById(b.getAttribute('aria-describedby') ?? '')?.textContent).toContain('Format tanggal tidak valid')
    expect(document.activeElement).toBe(a)
  })

  it('S2: filter tidak memuat ulang di tengah ketikan — model hanya dipancarkan saat tanggal lengkap & sah', async () => {
    const w = mount(UiDatePicker, { props: { modelValue: '2026-12-23' }, attachTo: document.body })
    const el = w.get('input').element as HTMLInputElement
    el.focus()
    el.setSelectionRange(0, 10)
    await ketikHuruf(el, '0')
    await ketikHuruf(el, '1')
    await ketikHuruf(el, '0')
    await ketikHuruf(el, '2')
    await ketikHuruf(el, '202')
    expect(w.emitted('update:modelValue')).toBeUndefined()
    await ketikHuruf(el, '6')
    expect(el.value).toBe('01/02/2026')
    expect(w.emitted('update:modelValue')).toEqual([['2026-02-01']])
  })

  it('popup kalender tetap tersedia di samping masker', async () => {
    mountField('date')
    q<HTMLButtonElement>('[data-testid="ui-date-toggle"]')?.click()
    await flushPromises()
    expect(q('[data-testid="ui-date-panel"]')?.getAttribute('role')).toBe('dialog')
  })
})

describe('UiDatePicker', () => {
  it('menampilkan dd/mm/yyyy dari nilai YYYY-MM-DD; mengetik tanggal lengkap mengirim YYYY-MM-DD (semua format ketikan)', async () => {
    mountField('date', '2026-08-17')
    const input = q<HTMLInputElement>('input[name="uji"]') as HTMLInputElement
    expect(input.value).toBe('17/08/2026')

    for (const text of ['18/08/2026', '19-08-2026', '20.08.2026', '21082026', '2026-08-22']) {
      await ketik(input, text)
      expect(nilai(), text).toBe(text.length === 10 && text.startsWith('2026') ? text : `2026-08-${text.slice(0, 2)}`)
    }
  })

  it('ketikan parsial tidak mengubah nilai; kosong mengosongkan; format salah saat blur dikosongkan + pesan error berperan alert', async () => {
    mountField('date', '2026-08-17')
    const input = q<HTMLInputElement>('input[name="uji"]') as HTMLInputElement

    await ketik(input, '18/08/20')
    expect(nilai()).toBe('2026-08-17')

    await ketik(input, '31/02/2026')
    input.dispatchEvent(new Event('blur'))
    await flushPromises()
    expect(nilai()).toBe('')
    expect(q('[role="alert"]')?.textContent).toContain('Format tanggal tidak valid')
    expect(input.getAttribute('aria-invalid')).toBe('true')

    await ketik(input, '')
    expect(nilai()).toBe('')
    expect(q('[role="alert"]')).toBeNull()
  })

  it('blur merapikan ketikan ISO menjadi dd/mm/yyyy', async () => {
    mountField('date')
    const input = q<HTMLInputElement>('input[name="uji"]') as HTMLInputElement
    await ketik(input, '2026-08-17')
    expect(nilai()).toBe('2026-08-17')
    input.dispatchEvent(new Event('blur'))
    await flushPromises()
    expect(input.value).toBe('17/08/2026')
  })

  it('tombol kalender membuka dialog berisi grid bulan; klik hari memilih, menutup, dan mengembalikan fokus ke kolom', async () => {
    mountField('date', '2026-10-20')
    const toggle = q<HTMLButtonElement>('[data-testid="ui-date-toggle"]') as HTMLButtonElement
    expect(toggle.getAttribute('aria-expanded')).toBe('false')

    toggle.click()
    await flushPromises()

    const panel = q('[data-testid="ui-date-panel"]')
    expect(panel?.getAttribute('role')).toBe('dialog')
    expect(toggle.getAttribute('aria-expanded')).toBe('true')
    expect(q('[data-testid="ui-date-title"]')?.textContent).toBe('Oktober 2026')
    const grid = q('table[role="grid"]')
    expect(grid?.getAttribute('aria-label')).toBe('Oktober 2026')
    expect([...(grid?.querySelectorAll('th') ?? [])].map((t) => t.textContent?.trim())).toEqual(['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'])

    const day = (iso: string) => q<HTMLButtonElement>(`[data-iso="${iso}"]`) as HTMLButtonElement
    expect(day('2026-10-20').getAttribute('aria-label')).toBe('20 Oktober 2026')
    expect(day('2026-10-20').closest('td')?.getAttribute('aria-selected')).toBe('true')
    expect(day('2026-10-21').closest('td')?.getAttribute('aria-selected')).toBe('false')

    day('2026-10-25').click()
    await flushPromises()

    expect(nilai()).toBe('2026-10-25')
    expect(q('[data-testid="ui-date-panel"]')).toBeNull()
    expect((q('input[name="uji"]') as HTMLInputElement).value).toBe('25/10/2026')
    expect(document.activeElement).toBe(q('input[name="uji"]'))
  })

  it('navigasi bulan dan tahun lewat tombol header', async () => {
    mountField('date', '2026-10-20')
    q<HTMLButtonElement>('[data-testid="ui-date-toggle"]')?.click()
    await flushPromises()

    q<HTMLButtonElement>('[data-testid="ui-date-next-month"]')?.click()
    await flushPromises()
    expect(q('[data-testid="ui-date-title"]')?.textContent).toBe('November 2026')
    q<HTMLButtonElement>('[data-testid="ui-date-prev-year"]')?.click()
    await flushPromises()
    expect(q('[data-testid="ui-date-title"]')?.textContent).toBe('November 2025')
    q<HTMLButtonElement>('[data-testid="ui-date-prev-month"]')?.click()
    await flushPromises()
    expect(q('[data-testid="ui-date-title"]')?.textContent).toBe('Oktober 2025')
  })

  it('keyboard di grid: panah, Home/End, PageUp/PageDown (Shift = tahun), Enter memilih, Esc menutup', async () => {
    mountField('date', '2026-10-20') // Selasa
    q<HTMLButtonElement>('[data-testid="ui-date-toggle"]')?.click()
    await flushPromises()

    const focused = () => (document.activeElement as HTMLElement | null)?.getAttribute('data-iso')
    expect(focused()).toBe('2026-10-20')

    const grid = q('table[role="grid"]') as HTMLElement
    const press = async (k: string, init: KeyboardEventInit = {}) => key(document.activeElement ?? grid, k, init)

    await press('ArrowRight')
    expect(focused()).toBe('2026-10-21')
    await press('ArrowDown')
    expect(focused()).toBe('2026-10-28')
    await press('ArrowLeft')
    expect(focused()).toBe('2026-10-27')
    await press('ArrowUp')
    expect(focused()).toBe('2026-10-20')
    await press('Home')
    expect(focused()).toBe('2026-10-19') // Senin
    await press('End')
    expect(focused()).toBe('2026-10-25') // Minggu
    await press('PageDown')
    expect(focused()).toBe('2026-11-25')
    expect(q('[data-testid="ui-date-title"]')?.textContent).toBe('November 2026')
    await press('PageUp', { shiftKey: true })
    expect(focused()).toBe('2025-11-25')
    // Roving tabindex: hanya sel fokus yang tabindex 0.
    expect(qa('[data-iso][tabindex="0"]')).toHaveLength(1)

    await press('Enter')
    // Enter pada <button> memicu klik (perilaku native); jsdom tidak melakukannya otomatis → klik eksplisit.
    ;(document.activeElement as HTMLElement).click()
    await flushPromises()
    expect(nilai()).toBe('2025-11-25')
    expect(q('[data-testid="ui-date-panel"]')).toBeNull()
  })

  it('Escape menutup kalender tanpa mengubah nilai dan mengembalikan fokus ke kolom', async () => {
    mountField('date', '2026-10-20')
    q<HTMLButtonElement>('[data-testid="ui-date-toggle"]')?.click()
    await flushPromises()
    expect(q('[data-testid="ui-date-panel"]')).not.toBeNull()

    await key(document.activeElement as Element, 'Escape')
    expect(q('[data-testid="ui-date-panel"]')).toBeNull()
    expect(nilai()).toBe('2026-10-20')
    expect(document.activeElement).toBe(q('input[name="uji"]'))
  })

  it('min/max: hari di luar rentang aria-disabled dan tidak bisa dipilih; ketikan di luar rentang ditolak', async () => {
    mountField('date', '2026-10-20', { min: '2026-10-10', max: '2026-10-25' })
    q<HTMLButtonElement>('[data-testid="ui-date-toggle"]')?.click()
    await flushPromises()

    const luar = q<HTMLButtonElement>('[data-iso="2026-10-05"]') as HTMLButtonElement
    expect(luar.getAttribute('aria-disabled')).toBe('true')
    luar.click()
    await flushPromises()
    expect(nilai()).toBe('2026-10-20')
    expect(q('[data-testid="ui-date-panel"]')).not.toBeNull()
    expect(q('[data-iso="2026-10-12"]')?.getAttribute('aria-disabled')).toBeNull()

    q<HTMLButtonElement>('[data-iso="2026-10-12"]')?.click()
    await flushPromises()
    expect(nilai()).toBe('2026-10-12')

    const input = q<HTMLInputElement>('input[name="uji"]') as HTMLInputElement
    await ketik(input, '01/10/2026')
    // CR-212: di luar rentang → nilai lama tidak dipertahankan, galat inline langsung tampil (tanpa menunggu blur).
    expect(nilai()).toBe('')
    expect(q('[role="alert"]')?.textContent).toContain('di luar rentang')
    input.dispatchEvent(new Event('blur'))
    await flushPromises()
    expect(nilai()).toBe('')
    expect(q('[role="alert"]')?.textContent).toContain('di luar rentang')
  })

  it('"Hari ini" memilih tanggal LOKAL hari ini (bukan tanggal UTC) dan "Kosongkan" menghapus nilai', async () => {
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date(2026, 9, 20, 0, 30, 0)) // 20 Okt 00:30 lokal
    mountField('date')
    q<HTMLButtonElement>('[data-testid="ui-date-toggle"]')?.click()
    await flushPromises()

    expect(q('[data-iso="2026-10-20"]')?.getAttribute('aria-current')).toBe('date')
    q<HTMLButtonElement>('[data-testid="ui-date-today"]')?.click()
    await flushPromises()
    expect(nilai()).toBe('2026-10-20')

    q<HTMLButtonElement>('[data-testid="ui-date-toggle"]')?.click()
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="ui-date-clear"]')?.click()
    await flushPromises()
    expect(nilai()).toBe('')
    expect((q('input[name="uji"]') as HTMLInputElement).value).toBe('')
  })

  it('disabled: kolom dan tombol tidak bisa dipakai', async () => {
    mountField('date', '2026-10-20', { disabled: true })
    const toggle = q<HTMLButtonElement>('[data-testid="ui-date-toggle"]') as HTMLButtonElement
    expect(toggle.disabled).toBe(true)
    expect((q('input[name="uji"]') as HTMLInputElement).disabled).toBe(true)
    toggle.click()
    await flushPromises()
    expect(q('[data-testid="ui-date-panel"]')).toBeNull()
  })

  it('label terhubung ke kolom ketik (for/id) dan wajib bertanda aria-required', () => {
    mountField('date', '', { required: true })
    const label = q('label') as HTMLLabelElement
    const input = q<HTMLInputElement>('input[name="uji"]') as HTMLInputElement
    expect(label.htmlFor).toBe(input.id)
    expect(input.getAttribute('aria-required')).toBe('true')
  })
})

describe('UiTimePicker', () => {
  it('menampilkan HH:mm; mengetik jam lengkap mengirim HH:mm (H:mm, HH.mm, HHmm); salah format saat blur dikosongkan + pesan', async () => {
    mountField('time', '08:05')
    const input = q<HTMLInputElement>('input[name="uji"]') as HTMLInputElement
    expect(input.value).toBe('08:05')

    for (const [text, hasil] of [['9:30', '09:30'], ['10.45', '10:45'], ['1115', '11:15']] as const) {
      await ketik(input, text)
      expect(nilai(), text).toBe(hasil)
    }

    await ketik(input, '25:99')
    input.dispatchEvent(new Event('blur'))
    await flushPromises()
    expect(nilai()).toBe('')
    expect(q('[role="alert"]')?.textContent).toContain('Format jam tidak valid')
  })

  it('popup berisi dua listbox (Jam, Menit); klik jam lalu menit memilih dan menutup', async () => {
    mountField('time', '08:05')
    q<HTMLButtonElement>('[data-testid="ui-time-toggle"]')?.click()
    await flushPromises()

    const listboxes = qa('[role="listbox"]')
    expect(listboxes).toHaveLength(2)
    expect(qa('[data-col="h"]')).toHaveLength(24)
    expect(q('[data-col="h"][data-value="8"]')?.getAttribute('aria-selected')).toBe('true')
    expect(q('[data-col="m"][data-value="5"]')?.getAttribute('aria-selected')).toBe('true')

    q<HTMLButtonElement>('[data-col="h"][data-value="13"]')?.click()
    await flushPromises()
    expect(nilai()).toBe('13:05')
    expect(q('[data-testid="ui-time-panel"]')).not.toBeNull() // jam: tetap terbuka

    q<HTMLButtonElement>('[data-col="m"][data-value="30"]')?.click()
    await flushPromises()
    expect(nilai()).toBe('13:30')
    expect(q('[data-testid="ui-time-panel"]')).toBeNull()
  })

  it('keyboard: ↑/↓ dalam kolom, → pindah ke Menit, Enter/klik memilih, Esc menutup', async () => {
    mountField('time', '08:00')
    q<HTMLButtonElement>('[data-testid="ui-time-toggle"]')?.click()
    await flushPromises()

    const at = () => {
      const el = document.activeElement as HTMLElement
      return `${el.getAttribute('data-col')}${el.getAttribute('data-value')}`
    }
    expect(at()).toBe('h8')
    await key(document.activeElement as Element, 'ArrowDown')
    expect(at()).toBe('h9')
    await key(document.activeElement as Element, 'End')
    expect(at()).toBe('h23')
    await key(document.activeElement as Element, 'Home')
    expect(at()).toBe('h0')
    await key(document.activeElement as Element, 'ArrowRight')
    expect(at()).toBe('m0')
    await key(document.activeElement as Element, 'ArrowDown')
    expect(at()).toBe('m5')
    ;(document.activeElement as HTMLElement).click()
    await flushPromises()
    expect(nilai()).toBe('08:05')
    expect(q('[data-testid="ui-time-panel"]')).toBeNull()

    q<HTMLButtonElement>('[data-testid="ui-time-toggle"]')?.click()
    await flushPromises()
    await key(document.activeElement as Element, 'Escape')
    expect(q('[data-testid="ui-time-panel"]')).toBeNull()
    expect(nilai()).toBe('08:05')
  })
})

describe('UiMonthPicker', () => {
  it('menampilkan mm/yyyy dari YYYY-MM; mengetik bulan lengkap mengirim YYYY-MM; salah format saat blur dikosongkan + pesan', async () => {
    mountField('month', '2026-10')
    const input = q<HTMLInputElement>('input[name="uji"]') as HTMLInputElement
    expect(input.value).toBe('10/2026')

    for (const [text, hasil] of [['11/2026', '2026-11'], ['3-2027', '2027-03'], ['2028-12', '2028-12']] as const) {
      await ketik(input, text)
      expect(nilai(), text).toBe(hasil)
    }

    await ketik(input, '13/2026')
    input.dispatchEvent(new Event('blur'))
    await flushPromises()
    expect(nilai()).toBe('')
    expect(q('[role="alert"]')?.textContent).toContain('Format bulan tidak valid')
  })

  it('popup: header tahun, 12 bulan; klik memilih dan menutup; navigasi tahun', async () => {
    mountField('month', '2026-10')
    q<HTMLButtonElement>('[data-testid="ui-month-toggle"]')?.click()
    await flushPromises()

    expect(q('[data-testid="ui-month-year"]')?.textContent).toBe('2026')
    expect(qa('[data-month]')).toHaveLength(12)
    expect(q('[data-month="10"]')?.getAttribute('aria-pressed')).toBe('true')
    expect(q('[data-month="10"]')?.getAttribute('aria-label')).toBe('Oktober 2026')

    q<HTMLButtonElement>('[data-testid="ui-month-next-year"]')?.click()
    await flushPromises()
    expect(q('[data-testid="ui-month-year"]')?.textContent).toBe('2027')

    q<HTMLButtonElement>('[data-month="2"]')?.click()
    await flushPromises()
    expect(nilai()).toBe('2027-02')
    expect(q('[data-testid="ui-month-panel"]')).toBeNull()
    expect((q('input[name="uji"]') as HTMLInputElement).value).toBe('02/2027')
  })

  it('keyboard: ←/→ ±1 bulan, ↑/↓ ±3, PageUp/PageDown ±1 tahun, Home/End, Esc menutup', async () => {
    mountField('month', '2026-10')
    q<HTMLButtonElement>('[data-testid="ui-month-toggle"]')?.click()
    await flushPromises()

    const at = () => (document.activeElement as HTMLElement).getAttribute('data-month')
    const year = () => q('[data-testid="ui-month-year"]')?.textContent
    expect(at()).toBe('10')

    await key(document.activeElement as Element, 'ArrowRight')
    expect(at()).toBe('11')
    await key(document.activeElement as Element, 'ArrowRight')
    await key(document.activeElement as Element, 'ArrowRight') // lewat Desember → Januari tahun berikut
    expect([at(), year()]).toEqual(['1', '2027'])
    await key(document.activeElement as Element, 'ArrowDown')
    expect(at()).toBe('4')
    await key(document.activeElement as Element, 'ArrowUp')
    expect(at()).toBe('1')
    await key(document.activeElement as Element, 'PageUp')
    expect(year()).toBe('2026')
    await key(document.activeElement as Element, 'End')
    expect(at()).toBe('12')
    await key(document.activeElement as Element, 'Home')
    expect(at()).toBe('1')

    await key(document.activeElement as Element, 'Escape')
    expect(q('[data-testid="ui-month-panel"]')).toBeNull()
    expect(nilai()).toBe('2026-10')
    expect(document.activeElement).toBe(q('input[name="uji"]'))
  })
})

describe('CR-081: lebar & gaya kontrol picker', () => {
  const INPUT = { date: 'ui-date-input', time: 'ui-time-input', month: 'ui-month-input' } as const

  it.each(['date', 'time', 'month'] as const)('%s lewat UiTextField: kelas field + selalu w-full min-w-0 (tidak melebihi wadah)', (type) => {
    mountField(type)
    const input = q<HTMLInputElement>(`[data-testid="${INPUT[type]}"]`)!
    expect([...input.classList]).toEqual(expect.arrayContaining(['block', 'w-full', 'min-w-0', 'border', 'pr-11']))
    expect(input.parentElement!.classList).toContain('w-full')
    expect(input.parentElement!.classList).toContain('min-w-0')
  })

  it.each([
    ['date', UiDatePicker],
    ['time', UiTimePicker],
    ['month', UiMonthPicker],
  ] as const)('%s dipakai langsung tanpa controlClass: gaya kontrol bawaan (border, h-11, rounded) dan mengisi wadah', (type, Komponen) => {
    mount(Komponen, { props: { modelValue: '', ariaLabel: 'Uji' }, attachTo: document.body })
    const input = q<HTMLInputElement>(`[data-testid="${INPUT[type]}"]`)!
    expect([...input.classList]).toEqual(expect.arrayContaining(['block', 'h-11', 'w-full', 'min-w-0', 'rounded-lg', 'border', 'border-slate-300', 'pr-11']))
  })

  it('dipakai langsung: invalid → border-danger; disabled → latar abu tanpa cincin fokus', () => {
    mount(UiMonthPicker, { props: { modelValue: '', ariaLabel: 'Uji', invalid: true }, attachTo: document.body })
    expect(q('[data-testid="ui-month-input"]')!.classList).toContain('border-danger')
    document.body.innerHTML = ''
    mount(UiMonthPicker, { props: { modelValue: '', ariaLabel: 'Uji', disabled: true }, attachTo: document.body })
    const input = q('[data-testid="ui-month-input"]')!
    expect(input.classList).toContain('bg-slate-100')
    expect(input.className).not.toMatch(/focus:ring/)
  })
})
