/**
 * Komponen design system redesign (Laporan Redesign bab 3 + pola bab 4): perilaku, state, dan aksesibilitasnya.
 * Tampilan piksel dicek di browser terhadap mockup; test ini mengunci kontrak (props, event, atribut ARIA, state).
 */
import { h } from 'vue'
import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import {
  UiAvatar,
  UiBadge,
  UiBarChart,
  UiButton,
  UiCard,
  UiCheckbox,
  UiDonutChart,
  UiNotice,
  UiPagination,
  UiProgressBar,
  UiRadioGroup,
  UiSearchInput,
  UiSelect,
  UiSparkline,
  UiStatTile,
  UiStepper,
  UiTabs,
  UiTextField,
} from '..'

describe('UiButton', () => {
  it('bawaan: Primary solid navy V5 #2D3F9A (CR-194; dulu biru #217AFF), type="button"', () => {
    const w = mount(UiButton, { slots: { default: 'Simpan' } })
    expect(w.element.tagName).toBe('BUTTON')
    expect(w.attributes('type')).toBe('button')
    expect(w.classes()).toContain('bg-brand-primary')
    expect(w.text()).toBe('Simpan')
  })

  it.each([
    ['solid', 'error', 'bg-danger'],
    ['outline', 'success', 'border-success'],
    ['ghost', 'warning', 'text-warning-strong'], // CR-194 R1: teks warning V5 di atas putih memakai tingkat strong
    ['soft', 'secondary', 'bg-slate-100'],
  ] as const)('appearance %s + variant %s → kelas %s', (appearance, variant, cls) => {
    expect(mount(UiButton, { props: { appearance, variant } }).classes()).toContain(cls)
  })

  it('disabled & loading menonaktifkan tombol; loading memberi aria-busy dan spinner', () => {
    expect(mount(UiButton, { props: { disabled: true } }).attributes('disabled')).toBeDefined()
    const loading = mount(UiButton, { props: { loading: true } })
    expect(loading.attributes('disabled')).toBeDefined()
    expect(loading.attributes('aria-busy')).toBe('true')
    expect(loading.find('svg.animate-spin').exists()).toBe(true)
  })

  it('`href` merender <a>; `to` merender RouterLink; keduanya jatuh ke <button> saat disabled', async () => {
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/x', name: 'x', component: { render: () => null } }] })
    await router.push('/x')

    expect(mount(UiButton, { props: { href: '/luar' } }).element.tagName).toBe('A')
    const link = mount(UiButton, { props: { to: { name: 'x' } }, global: { plugins: [router] } })
    expect(link.attributes('href')).toBe('/x')
    expect(mount(UiButton, { props: { to: { name: 'x' }, disabled: true }, global: { plugins: [router] } }).element.tagName).toBe('BUTTON')
  })

  it('block melebar penuh', () => {
    expect(mount(UiButton, { props: { block: true } }).classes()).toContain('w-full')
  })
})

describe('UiTextField', () => {
  it('label terhubung ke input (for/id), tanda wajib, dan emit update:modelValue', async () => {
    const w = mount(UiTextField, { props: { label: 'Nama', required: true, modelValue: '' } })
    const label = w.get('label')
    const input = w.get('input')
    expect(label.attributes('for')).toBe(input.attributes('id'))
    expect(label.text()).toContain('*')

    await input.setValue('Budi')
    expect(w.emitted('update:modelValue')?.[0]).toEqual(['Budi'])
  })

  it('state error: border & teks bantu merah (label tetap gelap, V5 CR-195), aria-invalid, teks bantu ter-refer lewat aria-describedby', () => {
    const w = mount(UiTextField, { props: { label: 'NIK', state: 'error', helpText: 'NIK harus 16 digit' } })
    const input = w.get('input')
    expect(input.classes()).toContain('border-danger')
    expect(w.get('label').classes()).toContain('text-v5-text')
    expect(w.get('[role="alert"]').classes()).toContain('text-danger')
    expect(input.attributes('aria-invalid')).toBe('true')
    expect(w.get(`#${input.attributes('aria-describedby')}`).text()).toBe('NIK harus 16 digit')
  })

  it('state success hijau; disabled abu + tidak bisa diisi; inputmode diteruskan ke <input>', () => {
    expect(mount(UiTextField, { props: { state: 'success' } }).get('input').classes()).toContain('border-success')
    const disabled = mount(UiTextField, { props: { disabled: true, inputmode: 'numeric' } }).get('input')
    expect(disabled.attributes('disabled')).toBeDefined()
    expect(disabled.attributes('inputmode')).toBe('numeric')
  })

  it('tampilan outlined menaruh label pada takik garis tepi (absolute)', () => {
    const w = mount(UiTextField, { props: { label: 'Label', appearance: 'outlined' } })
    expect(w.get('label').classes()).toContain('absolute')
  })
})

describe('UiSelect', () => {
  const options = [{ value: 'a', label: 'Opsi A' }]

  it('opsi placeholder terkunci kecuali clearable (filter "Semua ...")', () => {
    expect(mount(UiSelect, { props: { options } }).get('option').attributes('disabled')).toBeDefined()
    expect(mount(UiSelect, { props: { options, clearable: true } }).get('option').attributes('disabled')).toBeUndefined()
  })

  it('emit nilai terpilih; label ada → aria-label tidak dipasang; tanpa label memakai ariaLabel', async () => {
    const w = mount(UiSelect, { props: { options, label: 'Agama' } })
    await w.get('select').setValue('a')
    expect(w.emitted('update:modelValue')?.[0]).toEqual(['a'])
    expect(w.get('[role="combobox"]').attributes('aria-label')).toBeUndefined()

    expect(mount(UiSelect, { props: { options, ariaLabel: 'Jumlah baris' } }).get('[role="combobox"]').attributes('aria-label')).toBe('Jumlah baris')
  })

  it('state error memerahkan border dan menampilkan teks bantu', () => {
    const w = mount(UiSelect, { props: { options, state: 'error', helpText: 'Wajib dipilih' } })
    expect(w.get('[role="combobox"]').classes()).toContain('border-danger')
    expect(w.text()).toContain('Wajib dipilih')
  })
})

describe('UiCheckbox & UiRadioGroup', () => {
  it('checkbox: emit boolean; disabled tidak bisa diubah', async () => {
    const w = mount(UiCheckbox, { props: { label: 'Setuju', modelValue: false } })
    const input = w.get('input')
    input.element.checked = true
    await input.trigger('change')
    expect(w.emitted('update:modelValue')?.[0]).toEqual([true])
    expect(mount(UiCheckbox, { props: { disabled: true } }).get('input').attributes('disabled')).toBeDefined()
  })

  it('checkbox tercentang menampilkan tanda centang (svg)', () => {
    expect(mount(UiCheckbox, { props: { modelValue: true } }).find('svg').exists()).toBe(true)
    expect(mount(UiCheckbox, { props: { modelValue: false } }).find('svg').exists()).toBe(false)
  })

  it('radio: fieldset + legend, satu terpilih, emit nilai, tanda wajib', async () => {
    const w = mount(UiRadioGroup, {
      props: { label: 'Jenis Kelamin', required: true, modelValue: 'L', options: [{ value: 'L', label: 'Laki-Laki' }, { value: 'P', label: 'Perempuan' }] },
    })
    expect(w.get('legend').text()).toContain('Jenis Kelamin')
    expect(w.get('legend').text()).toContain('*')
    const radios = w.findAll('input[type="radio"]')
    expect(radios.map((r) => (r.element as HTMLInputElement).checked)).toEqual([true, false])

    await radios[1].trigger('change')
    expect(w.emitted('update:modelValue')?.[0]).toEqual(['P'])
  })

  it('radio disabled menonaktifkan semua pilihan', () => {
    const w = mount(UiRadioGroup, { props: { disabled: true, options: [{ value: 'a', label: 'A' }, { value: 'b', label: 'B' }] } })
    expect(w.findAll('input').every((i) => i.attributes('disabled') !== undefined)).toBe(true)
  })
})

describe('UiAvatar', () => {
  it('tanpa gambar → inisial (maks 2 huruf) dan role=img berlabel nama', () => {
    const w = mount(UiAvatar, { props: { name: 'Agung Dwi Putro' } })
    expect(w.text()).toBe('AD')
    expect(w.get('[role="img"]').attributes('aria-label')).toBe('Agung Dwi Putro')
  })

  it('gelar (Dr., S.Kom) & tanda baca tidak dihitung sebagai inisial; nama kosong → "?"', () => {
    expect(mount(UiAvatar, { props: { name: '(Dr.) Budi' } }).text()).toBe('B')
    expect(mount(UiAvatar, { props: { name: 'Dr. Budi Santoso, M.Si' } }).text()).toBe('BS')
    expect(mount(UiAvatar, { props: { name: 'Administrator' } }).text()).toBe('A')
    expect(mount(UiAvatar, { props: { name: '' } }).text()).toBe('?')
  })

  it('gambar gagal dimuat → jatuh ke inisial (tidak ada kotak rusak); src baru mencoba lagi', async () => {
    const w = mount(UiAvatar, { props: { name: 'Siti Aminah', src: 'https://contoh.test/x.png' } })
    expect(w.find('img').exists()).toBe(true)
    await w.get('img').trigger('error')
    expect(w.find('img').exists()).toBe(false)
    expect(w.text()).toBe('SA')

    await w.setProps({ src: 'https://contoh.test/y.png' })
    expect(w.find('img').exists()).toBe(true)
  })

  it('titik status hijau/merah dan bentuk rounded', () => {
    expect(mount(UiAvatar, { props: { name: 'A', status: 'online' } }).get('[aria-label="Aktif"]').classes()).toContain('bg-success')
    expect(mount(UiAvatar, { props: { name: 'A', status: 'offline' } }).get('[aria-label="Tidak aktif"]').classes()).toContain('bg-danger')
    expect(mount(UiAvatar, { props: { name: 'A', shape: 'rounded' } }).get('[role="img"]').classes()).toContain('rounded-2xl')
  })
})

describe('UiPagination', () => {
  const mountPg = (page: number, total = 50, perPage = 10) => mount(UiPagination, { props: { page, perPage, total } })

  it('info "Menampilkan a sampai b dari n data" (halaman terakhir terpotong, kosong → 0; CR-141)', () => {
    expect(mountPg(3).text()).toContain('Menampilkan 21 sampai 30 dari 50 data')
    expect(mountPg(6, 57).text()).toContain('Menampilkan 51 sampai 57 dari 57 data')
    expect(mountPg(1, 0).text()).toContain('Menampilkan 0 sampai 0 dari 0 data')
  })

  it('CR-197 (keputusan Horii 01-12): teks info memakai teks sekunder V5 #48484D, bukan muted', () => {
    const info = mountPg(1).get('[data-ui="pagination-info"]')
    expect(info.classes()).toContain('text-v5-text-secondary')
    expect(info.classes()).not.toContain('text-v5-text-muted')
  })

  it('CR-198 (U7, R1 P1) disabled: semua tombol aria-disabled + aria-busy (tetap bisa difokus); klik diabaikan', async () => {
    const w = mount(UiPagination, { props: { page: 2, perPage: 10, total: 50, disabled: true }, attachTo: document.body })
    const tombol = w.findAll('nav button')
    expect(tombol.every((b) => b.attributes('aria-disabled') === 'true')).toBe(true)
    // Atribut disabled asli hanya untuk batas halaman; halaman 2 dari 5 → tidak ada yang disabled.
    expect(tombol.some((b) => (b.element as HTMLButtonElement).disabled)).toBe(false)
    expect(w.get('nav').attributes('aria-busy')).toBe('true')
    ;(tombol.at(-1)!.element as HTMLButtonElement).focus()
    await tombol.at(-1)!.trigger('click')
    expect(w.emitted('update:page')).toBeUndefined()
    expect(document.activeElement).toBe(tombol.at(-1)!.element)
    await w.setProps({ disabled: false })
    expect(w.get('nav').attributes('aria-busy')).toBeUndefined()
    await w.findAll('nav button').at(-1)!.trigger('click')
    expect(w.emitted('update:page')).toEqual([[3]])
    // Batas halaman tetap memakai disabled asli.
    const w1 = mount(UiPagination, { props: { page: 1, perPage: 10, total: 50 } })
    expect((w1.get('button[aria-label="Halaman sebelumnya"]').element as HTMLButtonElement).disabled).toBe(true)
    w.unmount()
  })

  it('halaman aktif aria-current; halaman berikutnya bertanda biru muda', () => {
    const w = mountPg(3)
    const buttons = w.findAll('nav button').filter((b) => /^\d+$/.test(b.text()))
    const active = buttons.find((b) => b.attributes('aria-current') === 'page')
    expect(active?.text()).toBe('3')
    // CR-194 R1: tint lebih tipis + teks navy agar kontras >= 4,5:1 (dulu bg-brand-tertiary/15 + teks biru).
    expect(buttons.find((b) => b.text() === '4')?.classes()).toEqual(expect.arrayContaining(['bg-brand-tertiary/10', 'text-brand-primary']))
  })

  it('tombol sebelumnya/berikutnya nonaktif di tepi; klik mengirim halaman', async () => {
    const first = mountPg(1)
    expect(first.get('button[aria-label="Halaman sebelumnya"]').attributes('disabled')).toBeDefined()
    const last = mountPg(5)
    expect(last.get('button[aria-label="Halaman berikutnya"]').attributes('disabled')).toBeDefined()

    const w = mountPg(2)
    await w.get('button[aria-label="Halaman berikutnya"]').trigger('click')
    expect(w.emitted('update:page')?.[0]).toEqual([3])
  })

  it('klik halaman yang sedang aktif tidak memancarkan event', async () => {
    const w = mountPg(3)
    await w.findAll('nav button').find((b) => b.attributes('aria-current') === 'page')?.trigger('click')
    expect(w.emitted('update:page')).toBeUndefined()
  })
})

describe('UiProgressBar, UiDonutChart, UiSparkline', () => {
  it('progress: nilai dijepit 0–100 dan memakai atribut ARIA; max ≤ 0 → 0', () => {
    expect(mount(UiProgressBar, { props: { value: 150, max: 100 } }).attributes('aria-valuenow')).toBe('100')
    expect(mount(UiProgressBar, { props: { value: -5 } }).attributes('aria-valuenow')).toBe('0')
    expect(mount(UiProgressBar, { props: { value: 50, max: 0 } }).attributes('aria-valuenow')).toBe('0')
    expect(mount(UiProgressBar, { props: { value: 25, max: 50 } }).get('[role="progressbar"] > div').attributes('style')).toContain('width: 50%')
  })

  it('donat: tabel sr-only memuat jumlah & persentase tiap potongan; legenda tampil', () => {
    const w = mount(UiDonutChart, {
      props: { caption: 'Komposisi', slices: [{ label: 'PNS', value: 75, color: '#1C3964' }, { label: 'PPPK', value: 25, color: '#217AFF' }] },
    })
    // CR-064: sr-only di pembungkus <div>, bukan di <table> (display:table mengalahkannya dan melebarkan halaman).
    expect(w.find('table.sr-only').exists()).toBe(false)
    const table = w.get('div.sr-only > table')
    expect(table.text()).toContain('PNS')
    expect(table.text()).toContain('75.0%')
    expect(table.text()).toContain('25.0%')
    expect(w.findAll('circle')).toHaveLength(3) // latar + 2 potongan
    expect(w.get('svg').attributes('aria-label')).toBe('Komposisi')
  })

  it('CR-064: diagram batang — tabel data sr-only di pembungkus <div>, bukan table.sr-only', () => {
    const w = mount(UiBarChart, { props: { caption: 'Data', categories: ['A', 'B'], series: [{ label: 'PNS', color: '#000', values: [1, 2] }] } })
    expect(w.find('table.sr-only').exists()).toBe(false)
    expect(w.get('div.sr-only > table').text()).toContain('PNS')
  })

  it('donat kosong (total 0) tidak menggambar potongan dan persentasenya 0%', () => {
    const w = mount(UiDonutChart, { props: { slices: [{ label: 'X', value: 0, color: '#000' }], legend: 'none' } })
    expect(w.findAll('circle')).toHaveLength(1)
    expect(w.get('table').text()).toContain('0%')
    expect(w.find('ul').exists()).toBe(false)
  })

  it('sparkline: path digambar untuk ≥2 titik, kosong untuk <2; dekoratif (aria-hidden)', () => {
    const ok = mount(UiSparkline, { props: { points: [1, 3, 2, 5] } })
    expect(ok.get('svg').attributes('aria-hidden')).toBe('true')
    expect(ok.findAll('path')[1].attributes('d')).toMatch(/^M /)
    expect(mount(UiSparkline, { props: { points: [1] } }).findAll('path')[1].attributes('d')).toBe('')
  })
})

describe('UiTabs', () => {
  const items = [{ value: 'a', label: 'A' }, { value: 'b', label: 'B' }, { value: 'c', label: 'C' }]

  it('WAI-ARIA tablist: hanya tab aktif yang bisa difokus (roving tabindex)', () => {
    const w = mount(UiTabs, { props: { modelValue: 'b', items, ariaLabel: 'Uji' } })
    expect(w.get('[role="tablist"]').attributes('aria-label')).toBe('Uji')
    expect(w.findAll('[role="tab"]').map((t) => t.attributes('tabindex'))).toEqual(['-1', '0', '-1'])
    expect(w.findAll('[role="tab"]').map((t) => t.attributes('aria-selected'))).toEqual(['false', 'true', 'false'])
  })

  it('panah kanan/kiri berpindah tab (melingkar); klik memilih', async () => {
    const w = mount(UiTabs, { props: { modelValue: 'c', items }, attachTo: document.body })
    await w.get('[role="tablist"]').trigger('keydown', { key: 'ArrowRight' })
    expect(w.emitted('update:modelValue')?.[0]).toEqual(['a'])
    await w.get('[role="tablist"]').trigger('keydown', { key: 'ArrowLeft' })
    expect(w.emitted('update:modelValue')?.[1]).toEqual(['b'])

    await w.findAll('[role="tab"]')[0].trigger('click')
    expect(w.emitted('update:modelValue')?.[2]).toEqual(['a'])
    w.unmount()
  })

  it('varian pill: tab aktif latar primary-subtle #EEF1FE (CR-194; dulu kuning); underline: garis biru', () => {
    expect(mount(UiTabs, { props: { modelValue: 'a', items, variant: 'pill' } }).findAll('[role="tab"]')[0].classes()).toContain('bg-brand-secondary')
    expect(mount(UiTabs, { props: { modelValue: 'a', items } }).findAll('[role="tab"]')[0].classes()).toContain('border-brand-tertiary')
  })
})

describe('UiStepper, UiStatTile, UiBadge, UiCard, UiNotice, UiSearchInput', () => {
  it('stepper: langkah selesai bercentang, berjalan bercincin, belum pudar; garis ke langkah belum = abu', () => {
    const w = mount(UiStepper, { props: { steps: [{ label: 'Verifikasi', state: 'done' }, { label: 'Review', state: 'current' }, { label: 'SK', state: 'todo' }] } })
    expect(w.findAll('li')).toHaveLength(3)
    expect(w.findAll('svg')).toHaveLength(1) // hanya "done" yang bercentang
    const lines = w.findAll('li > span[aria-hidden="true"]')
    expect(lines[0].classes()).toContain('bg-info')
    expect(lines[1].classes()).toContain('bg-slate-200')
  })

  it('stat tile: sparkline hanya bila tren ≥2 titik; layout split menaruh label di atas nilai', () => {
    expect(mount(UiStatTile, { props: { label: 'Pensiun', value: 15 } }).find('svg').exists()).toBe(false)
    expect(mount(UiStatTile, { props: { label: 'Pensiun', value: 15, trend: [1, 2, 3] } }).find('svg').exists()).toBe(true)
    const split = mount(UiStatTile, { props: { label: 'Naik Pangkat', value: '0/100', layout: 'split', outlined: true, tone: 'danger' } })
    expect(split.classes()).toContain('border-danger/35')
    expect(split.text()).toContain('0/100')
  })

  it('stat tile CR-281: appearance v5 = label kapital kecil, angka berwarna untuk tone status, ikon bulat di kanan; bawaan tidak berubah', () => {
    const Ikon = { render: () => h('svg', { 'data-ikon': '' }) }
    const sukses = mount(UiStatTile, { props: { label: 'Sudah Dibuka', value: 84, tone: 'success', appearance: 'v5', icon: Ikon } })
    expect(sukses.attributes('data-appearance')).toBe('v5')
    expect(sukses.get('p').classes()).toEqual(expect.arrayContaining(['uppercase', 'font-semibold']))
    expect(sukses.get('p').text()).toBe('Sudah Dibuka')
    expect(sukses.get('[data-ui="stat-angka"]').classes()).toContain('text-success-strong')
    expect(sukses.get('[data-ui="stat-angka"]').text()).toBe('84')
    const lingkar = sukses.get('span[aria-hidden="true"]')
    expect(lingkar.classes()).toEqual(expect.arrayContaining(['rounded-full', 'bg-success-soft']))
    expect(sukses.element.lastElementChild).toBe(lingkar.element)

    expect(mount(UiStatTile, { props: { label: 'Belum Dibuka', value: 42, tone: 'warning', appearance: 'v5' } }).get('[data-ui="stat-angka"]').classes()).toContain('text-warning-strong')
    expect(mount(UiStatTile, { props: { label: 'Galat', value: 1, tone: 'danger', appearance: 'v5' } }).get('[data-ui="stat-angka"]').classes()).toContain('text-danger-strong')
    const netral = mount(UiStatTile, { props: { label: 'Total Data', value: 126, tone: 'neutral', appearance: 'v5' } })
    expect(netral.get('[data-ui="stat-angka"]').classes()).toContain('text-v5-text')
    expect(netral.find('span[aria-hidden="true"]').exists()).toBe(false)

    const bawaan = mount(UiStatTile, { props: { label: 'Pensiun', value: 15, tone: 'success' } })
    expect(bawaan.attributes('data-appearance')).toBeUndefined()
    expect(bawaan.classes()).toEqual(expect.arrayContaining(['rounded-card', 'shadow-card']))
    expect(bawaan.find('[data-ui="stat-angka"]').exists()).toBe(false)
    expect(bawaan.html()).not.toContain('uppercase')
  })

  it('badge: nada dan titik', () => {
    const w = mount(UiBadge, { props: { tone: 'success', dot: true }, slots: { default: 'Aktif' } })
    expect(w.classes()).toContain('bg-success-soft')
    expect(w.find('span[aria-hidden="true"]').exists()).toBe(true)
  })

  it('badge: selalu satu baris; teks panjang dipotong elipsis di dalam lebar wadah (CR-054, QA R2-I1)', () => {
    const w = mount(UiBadge, { slots: { default: 'Pegawai Pemerintah dengan Perjanjian Kerja' } })
    expect(w.classes()).toEqual(expect.arrayContaining(['whitespace-nowrap', 'max-w-full']))
    expect(w.get('span.truncate').text()).toBe('Pegawai Pemerintah dengan Perjanjian Kerja')
  })

  it('badge wrap (CR-204): teks panjang membungkus di dalam badge, tanpa nowrap/elipsis', () => {
    const w = mount(UiBadge, { props: { wrap: true }, slots: { default: 'Sudah Dibuka (02-12-2026 08:15:30)' } })
    expect(w.classes()).toEqual(expect.arrayContaining(['whitespace-normal', 'max-w-full']))
    expect(w.classes()).not.toContain('whitespace-nowrap')
    expect(w.find('span.truncate').exists()).toBe(false)
    expect(w.text()).toBe('Sudah Dibuka (02-12-2026 08:15:30)')
  })

  it('card: judul, subjudul, slot aksi & footer; tanpa header bila tak ada judul/slot', () => {
    const w = mount(UiCard, { props: { title: 'Judul', subtitle: 'Sub' }, slots: { actions: '<button>Aksi</button>', footer: 'Kaki', default: 'Isi' } })
    expect(w.get('h2').text()).toBe('Judul')
    expect(w.text()).toContain('Sub')
    expect(w.text()).toContain('Aksi')
    expect(w.text()).toContain('Kaki')
    expect(mount(UiCard, { slots: { default: 'Isi' } }).find('header').exists()).toBe(false)
  })

  it('notice: info/sukses role=status, peringatan/bahaya role=alert; tombol tutup hanya bila dismissible', async () => {
    expect(mount(UiNotice, { props: { tone: 'info' } }).attributes('role')).toBe('status')
    expect(mount(UiNotice, { props: { tone: 'success' } }).attributes('role')).toBe('status')
    expect(mount(UiNotice, { props: { tone: 'warning' } }).attributes('role')).toBe('alert')
    expect(mount(UiNotice, { props: { tone: 'danger' } }).attributes('role')).toBe('alert')

    expect(mount(UiNotice).find('button').exists()).toBe(false)
    const w = mount(UiNotice, { props: { dismissible: true } })
    await w.get('button[aria-label="Tutup pesan"]').trigger('click')
    expect(w.emitted('dismiss')).toHaveLength(1)
  })

  it('UiSearchInput CR-278: bawaan label hanya untuk pembaca layar; labelVisible menampilkannya dan tetap terhubung ke input lewat for/id', () => {
    const bawaan = mount(UiSearchInput, { props: { label: 'Cari NIP', modelValue: '' } })
    expect(bawaan.get('label').classes()).toContain('sr-only')

    const w = mount(UiSearchInput, { props: { label: 'Cari NIP', labelVisible: true, modelValue: '' }, attachTo: document.body })
    const label = w.get('label')
    expect(label.classes()).not.toContain('sr-only')
    expect(label.text()).toBe('Cari NIP')
    expect(label.attributes('for')).toBe(w.get('input').attributes('id'))
    expect(w.findAll('label')).toHaveLength(1)
    // Klik label = aktivasi kontrol yang ditunjuk `for` (perilaku bawaan label); elemen yang ditunjuk memang input ini.
    expect((label.element as HTMLLabelElement).control).toBe(w.get('input').element)
    w.unmount()
  })

  it('search input: label sr-only, emit nilai, Enter memicu submit', async () => {
    const w = mount(UiSearchInput, { props: { label: 'Cari berita', modelValue: '' } })
    expect(w.get('label').classes()).toContain('sr-only')
    const input = w.get('input')
    await input.setValue('kebijakan')
    expect(w.emitted('update:modelValue')?.[0]).toEqual(['kebijakan'])
    await input.trigger('keyup.enter')
    await flushPromises()
    expect(w.emitted('submit')).toHaveLength(1)
  })
})

describe('UiAvatar — tidak tertimpa latar di belakangnya (CR-060)', () => {
  it('inisial memakai latar OPAK (bukan transparan) dan avatar berada di layer z-10', () => {
    const w = mount(UiAvatar, { props: { name: 'Herry Widjaja' } })
    const inisial = w.get('[role="img"]')

    expect(w.classes()).toEqual(expect.arrayContaining(['relative', 'z-10']))
    // Latar transparan (mis. bg-brand-tertiary/10) membuat pita navy di belakangnya tembus; harus warna penuh.
    // CR-194 R1: latar opak memakai token primary-subtle (dulu heks bg-[#E8F1FF]).
    expect(inisial.classes()).toContain('bg-brand-secondary')
    expect(inisial.classes().some((c) => /\/\d+$/.test(c) && c.startsWith('bg-'))).toBe(false)
  })
})
