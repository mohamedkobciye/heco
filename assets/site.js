// HECO student site — filters, scroll reveal, counters, menu
document.getElementById('filters')?.addEventListener('click', e => {
  const b = e.target.closest('button'); if (!b) return;
  document.querySelectorAll('#filters button').forEach(x => x.classList.toggle('on', x === b));
  document.querySelectorAll('.prod').forEach(p => p.style.display = b.dataset.f === 'all' || p.dataset.g === b.dataset.f ? '' : 'none');
});

const io = new IntersectionObserver(es => es.forEach(en => {
  if (!en.isIntersecting) return;
  en.target.classList.add('in');
  en.target.querySelectorAll('[data-count]').forEach(el => {
    const end = +el.dataset.count, dec = +el.dataset.dec || 0, suf = el.dataset.suffix || '', t0 = performance.now();
    const tick = t => { const k = Math.min(1, (t - t0) / 1200); el.textContent = (end * (1 - Math.pow(1 - k, 3))).toLocaleString('en-US', {minimumFractionDigits: dec, maximumFractionDigits: dec}) + suf; if (k < 1) requestAnimationFrame(tick); };
    requestAnimationFrame(tick);
  });
  io.unobserve(en.target);
}), {threshold: .15});
document.querySelectorAll('.rv').forEach(el => io.observe(el));

addEventListener('scroll', () => document.getElementById('nav').classList.toggle('scrolled', scrollY > 10));
document.querySelectorAll('.nav-links a').forEach(a => a.addEventListener('click', () => document.getElementById('links').classList.remove('open')));
// show the contact section straight away after sending a message
if (location.hash === '#contact') document.querySelectorAll('#contact .rv').forEach(el => el.classList.add('in'));
