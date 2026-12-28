// اندازه‌گیری شنیدن یک اپیزود: فقط زمانی که صدا واقعاً پخش می‌شود شمرده می‌شود، نه جلو زدن.
const START_SECONDS = 5;
const REPORT_EVERY = 20;
// فاصلهٔ بیشتر از این بین دو گزارش پخش‌کننده یعنی کاربر جابه‌جا کرده است.
const MAX_STEP = 5;

/** @param send تابعی که {session, seconds, heard} را می‌فرستد. */
export function createListening(send, newSession) {
  let session, heard, seconds, last, reported;
  const reset = () => {
    session = newSession();
    heard = new Array(100).fill("0");
    seconds = 0;
    last = null;
    reported = 0;
  };
  reset();

  function report() {
    if (seconds < START_SECONDS || seconds === reported) return;
    reported = seconds;
    send({ session, seconds: Math.round(seconds), heard: heard.join("") });
  }

  return {
    /** با هر timeupdate در حال پخش. */
    tick(position, duration) {
      const step = last === null ? 0 : position - last;
      const from = last;
      last = position;
      if (!(duration > 0) || step <= 0 || step > MAX_STEP) return;
      seconds += step;
      const end = Math.min(99, Math.floor((position / duration) * 100));
      for (let part = Math.floor((from / duration) * 100); part <= end; part += 1) heard[part] = "1";
      if (seconds - reported >= (reported ? REPORT_EVERY : START_SECONDS)) report();
    },
    /** جابه‌جایی: نقطهٔ قبلی دیگر مبنای محاسبه نیست. */
    seeked(position) { last = position; },
    report,
    /** پایان صدا؛ پخش دوباره یک پخش تازه است. */
    finish() { report(); reset(); },
  };
}
