// مشترک بین صفحهٔ پادکست مرکز، بخش مدیریت و پنل مرکزی.
import axios from "axios";

export const faNumber = (value) => Number(value || 0).toLocaleString("fa-IR", { useGrouping: false });

const faDigits = (value) => String(value).replace(/\d/g, (digit) => "۰۱۲۳۴۵۶۷۸۹"[digit]);

export function clock(seconds, latin = false) {
  const total = Math.max(0, Math.floor(Number(seconds) || 0));
  const pad = (value) => String(value).padStart(2, "0");
  const hours = Math.floor(total / 3600);
  const minutes = Math.floor(total / 60) % 60;
  const text = hours ? `${hours}:${pad(minutes)}:${pad(total % 60)}` : `${minutes}:${pad(total % 60)}`;
  return latin ? text : faDigits(text);
}

/** «1:02:05» یا «۵۳:۱۷» به ثانیه؛ مقدار نامعتبر null است. */
export function parseClock(text) {
  const latin = String(text || "").trim()
    .replace(/[۰-۹]/g, (digit) => "۰۱۲۳۴۵۶۷۸۹".indexOf(digit))
    .replace(/[٠-٩]/g, (digit) => "٠١٢٣٤٥٦٧٨٩".indexOf(digit));
  if (!/^\d{1,3}(:[0-5]?\d){1,2}$/.test(latin)) return null;
  return latin.split(":").reduce((sum, part) => sum * 60 + Number(part), 0);
}

export const faDate = (value) => faDigits(value || "");

export const faDateTime = (value) => (value
  ? new Date(value).toLocaleString("fa-IR-u-ca-persian", { timeZone: "Asia/Tehran", year: "numeric", month: "long", day: "numeric", hour: "2-digit", minute: "2-digit" })
  : "");

export const EPISODE_STATES = { draft: "پیش‌نویس", scheduled: "در انتظار زمان انتشار", published: "منتشرشده" };

export const BANNER_STATES = {
  showing: "در حال نمایش",
  scheduled: "هنوز شروع نشده",
  ended: "پایان‌یافته",
  off: "خاموش",
  waiting: "منتظر انتشار اپیزود",
};

export const AUDIO_ACCEPT = ".mp3,.m4a,.aac,.ogg,.wav,audio/*";
export const IMAGE_ACCEPT = "image/jpeg,image/png,image/webp";

export function requestMessage(error, fallback) {
  const errors = error.response?.data?.errors;
  if (errors) return Object.values(errors).flat().filter(Boolean).join(" ");
  if (error.response?.status === 413) return "حجم فایل از سقف سرور بیشتر است.";
  return error.response?.data?.message || fallback;
}

/** مدت فایل از خود مرورگر خوانده می‌شود؛ اگر نشد null و تیم دستی وارد می‌کند. */
export function readAudioDuration(file) {
  return new Promise((resolve) => {
    const url = URL.createObjectURL(file);
    const audio = new Audio();
    const finish = (value) => {
      window.clearTimeout(timeout);
      audio.removeAttribute("src");
      URL.revokeObjectURL(url);
      resolve(Number.isFinite(value) && value > 0 ? Math.round(value) : null);
    };
    const timeout = window.setTimeout(() => finish(null), 15000);
    audio.preload = "metadata";
    audio.onloadedmetadata = () => finish(audio.duration);
    audio.onerror = () => finish(null);
    audio.src = url;
  });
}

// تکه‌ها از سقف پیش‌فرض آپلود PHP (۲ مگابایت) کوچک‌ترند تا به تنظیم سرور وابسته نباشد.
const CHUNK_BYTES = 1.5 * 1024 * 1024;

export async function uploadAudio(url, file, { onProgress, signal } = {}) {
  const uploadId = newUuid();
  const extension = (file.name.split(".").pop() || "").toLowerCase();
  let token = null;
  for (let offset = 0; offset < file.size; offset += CHUNK_BYTES) {
    const payload = new FormData();
    payload.append("upload_id", uploadId);
    payload.append("extension", extension);
    payload.append("offset", String(offset));
    payload.append("total", String(file.size));
    payload.append("chunk", file.slice(offset, offset + CHUNK_BYTES), "chunk");
    token = (await sendWithRetry(url, payload, signal)).token;
    onProgress?.(Math.min(1, (offset + CHUNK_BYTES) / file.size));
  }
  if (!token) throw new Error("upload incomplete");
  return token;
}

async function sendWithRetry(url, payload, signal) {
  for (let attempt = 0; ; attempt += 1) {
    try {
      return (await axios.post(url, payload, { signal })).data;
    } catch (error) {
      const temporary = !error.response || error.response.status >= 500;
      if (attempt >= 2 || !temporary || axios.isCancel(error)) throw error;
      await new Promise((resolve) => window.setTimeout(resolve, 1500 * (attempt + 1)));
    }
  }
}

// crypto.randomUUID فقط روی https و localhost هست.
export function newUuid() {
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  bytes[6] = (bytes[6] & 0x0f) | 0x40;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;
  const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, "0")).join("");
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
