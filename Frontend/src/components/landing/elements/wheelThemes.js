// قالب‌های ظاهری گردونهٔ شانس: قاب، حاشیه، چراغ‌ها، نشانگر و مرکز.
// رنگ اصلی (p.color) و رنگ هر بخش همچنان قابل تغییر است؛ قالب فقط پیشنهاد اولیه می‌دهد.

const VIVID = ['#e11d48', '#f97316', '#facc15', '#22c55e', '#06b6d4', '#3b82f6', '#8b5cf6', '#ec4899']

export const WHEEL_THEMES = [
  {
    key: 'classic', label: 'ساده', color: '#2563eb',
    palette: ['#2563eb', '#f59e0b', '#16a34a', '#e11d48', '#7c3aed', '#0ea5e9', '#ea580c', '#db2777'],
    inset: 0, rim: 'classic', pointer: 'triangle', hub: 'classic', text: '#fff', bulbs: 0,
  },
  {
    key: 'marquee', label: 'نمایشی چراغ‌دار', color: '#dc2626', palette: VIVID,
    inset: 10, rim: 'solid', pointer: 'pin', hub: 'gold', text: '#fff', bulbs: 20, bulbColor: '#fcd34d',
  },
  {
    key: 'stand', label: 'پایه‌دار', color: '#dc2626', palette: VIVID,
    inset: 10, rim: 'solid', pointer: 'pin', hub: 'gold', text: '#fff', bulbs: 16, bulbColor: '#fcd34d', stand: true,
  },
  {
    key: 'duotone', label: 'دو رنگ', color: '#b91c1c', palette: null, duotone: true,
    inset: 10, rim: 'solid', pointer: 'pin', hub: 'dark', text: '#fff', bulbs: 24, bulbColor: '#fde68a',
  },
  {
    key: 'neon', label: 'مدرن تیره', color: '#111827', palette: VIVID,
    inset: 9, rim: 'neon', pointer: 'bar', hub: 'dark', text: '#fff', bulbs: 0,
  },
  {
    key: 'gameshow', label: 'مسابقه‌ای', color: '#1f2937',
    palette: ['#ef4444', '#f59e0b', '#22c55e', '#3b82f6', '#eab308', '#16a34a', '#f97316', '#0ea5e9'],
    inset: 3, rim: 'thin', pointer: 'drop', hub: 'dome', text: '#111827', shade: true, bulbs: 0,
  },
  {
    key: 'pastel', label: 'پاستلی', color: '#ec4899',
    palette: ['#fbcfe8', '#bfdbfe', '#bbf7d0', '#fde68a', '#ddd6fe', '#fecaca', '#a5f3fc', '#fed7aa'],
    inset: 8, rim: 'soft', pointer: 'triangle', hub: 'soft', text: '#334155', bulbs: 12, bulbColor: '#fff',
  },
]

export const wheelTheme = (key) => WHEEL_THEMES.find((t) => t.key === key) || WHEEL_THEMES[0]
