/**
 * Skema Zod dinamis untuk form riwayat (ADR-026), dibangun dari FieldDef. Nilai form selalu string (input HTML);
 * angka/tanggal divalidasi formatnya, bukan diubah tipenya (konversi di riwayat.service). Field wajib → tidak boleh
 * kosong; field bersyarat (`showWhen`) hanya diperiksa wajibnya saat tampil; `requiredWhen` = wajib bila syaratnya terpenuhi. Validasi yang mengikat tetap di backend
 * (422 `errors.<kolom>`). Isian `multiselect` (nilai daftar, MAKE-018) tidak ikut skema ini — wajibnya (minimal satu)
 * diperiksa RiwayatFieldForm.
 */
import { z } from 'zod'

import { panjangKarakter } from '@/shared/ui/batasKarakter'

import { fieldVisible, fieldWajib, type FieldDef } from './riwayat.config'

/**
 * CR-212 R2: batas keras karakter kolom riwayat untuk input (`maxChars`) — angka sama dengan skema di bawah:
 * teks 255 / textarea 1000 (atau `f.max`), angka 20, rujukan 50; tanggal & pilihan tanpa batas ketik.
 */
export function batasField(f: FieldDef): number | undefined {
  if (f.type === 'date' || f.type === 'select') return undefined
  if (f.type === 'number') return 20
  if (f.type === 'ref') return 50
  return f.max ?? (f.type === 'textarea' ? 1000 : 255)
}

function fieldSchema(f: FieldDef): z.ZodTypeAny {
  const max = f.max ?? (f.type === 'textarea' ? 1000 : 255)
  let base: z.ZodTypeAny
  if (f.type === 'number') base = z.string().trim().regex(/^-?\d*(\.\d+)?$/, `${f.label} harus berupa angka`).max(20, `${f.label} terlalu panjang`)
  else if (f.type === 'date') base = z.string().trim().regex(/^(\d{4}-\d{2}-\d{2})?$/, `${f.label} tidak valid`)
  else if (f.type === 'select') {
    const allowed = (f.options ?? []).map((o) => o.value)
    base = z.string().trim().refine((v) => v === '' || allowed.includes(v), `${f.label} tidak valid`)
  } else if (f.type === 'ref') base = z.string().trim().max(50, `${f.label} tidak valid`)
  else base = z.string().trim().refine((s) => panjangKarakter(s) <= max, `${f.label} maksimal ${max} karakter`) // code point (CR-212 R2)
  return f.required && !f.showWhen ? z.string().trim().min(1, `${f.label} wajib diisi`).pipe(base) : base
}

export function buildRiwayatSchema(semua: readonly FieldDef[]) {
  const fields = semua.filter((f) => f.type !== 'multiselect')
  // Wajib bersyarat: wajib selama tampil (`required` + `showWhen`) atau `requiredWhen` (MAKE-018).
  const conditional = fields.filter((f) => (f.required && f.showWhen) || f.requiredWhen)
  return z.object(Object.fromEntries(fields.map((f) => [f.name, fieldSchema(f)]))).superRefine((values, ctx) => {
    const current = values as Record<string, string | undefined>
    for (const f of conditional) {
      if (fieldVisible(f, current) && fieldWajib(f, current) && String(current[f.name] ?? '').trim() === '') {
        ctx.addIssue({ code: z.ZodIssueCode.custom, path: [f.name], message: `${f.label} wajib diisi` })
      }
    }
  })
}
