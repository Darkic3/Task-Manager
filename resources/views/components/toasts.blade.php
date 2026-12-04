{{-- Reusable flash → toast. Include anywhere (app layout or guest pages). --}}
@php
    $toastMap = [
        'success' => ['✓', 'success', 5000],
        'status'  => ['✓', 'success', 5000],
        'error'   => ['!', 'error', 5000],
        'warning' => ['!', 'warning', 5000],
        'info'    => ['i', 'info', 5000],
        'message' => ['i', 'info', 5000],
    ];
    $toasts = [];
    foreach ($toastMap as $k => $meta) {
        if (session($k)) $toasts[$k] = [session($k), ...$meta];
    }
@endphp
@if($toasts)
<style>
.tm-toasts{position:fixed;top:72px;inset-inline-end:18px;z-index:1090;display:flex;flex-direction:column;gap:10px;width:min(360px,calc(100vw - 32px));pointer-events:none}
.tm-toast{--tm-accent:#64748b;--tm-ico-bg:#f1f5f9;--tm-tint:#fff;--tm-line:#e2e8f0;--tm-ink:#334155;--tm-ms:4200ms;pointer-events:auto;position:relative;display:flex;align-items:flex-start;gap:10px;padding:12px 13px 14px;border-radius:.75rem;border:1px solid var(--tm-line);background:var(--tm-tint);color:var(--tm-ink);font-size:.82rem;font-weight:600;line-height:1.65;overflow:hidden;box-shadow:0 18px 36px -22px rgba(15,23,42,.5),0 2px 8px -5px rgba(15,23,42,.18);animation:tmToastIn .3s cubic-bezier(.2,.9,.3,1.15)}
.tm-toast[data-tone="success"]{--tm-accent:#059669;--tm-ico-bg:#d1fae5;--tm-tint:#f7fefb;--tm-line:#a7f3d0;--tm-ink:#065f46}
.tm-toast[data-tone="error"]{--tm-accent:#dc2626;--tm-ico-bg:#fee2e2;--tm-tint:#fff8f8;--tm-line:#fecaca;--tm-ink:#7f1d1d}
.tm-toast[data-tone="warning"]{--tm-accent:#d97706;--tm-ico-bg:#fef3c7;--tm-tint:#fffdf5;--tm-line:#fde68a;--tm-ink:#78350f}
.tm-toast[data-tone="info"]{--tm-accent:#2563eb;--tm-ico-bg:#dbeafe;--tm-tint:#f7fbff;--tm-line:#bfdbfe;--tm-ink:#1e3a8a}
.tm-toast-ico{flex:none;display:flex;align-items:center;justify-content:center;width:27px;height:27px;border-radius:9px;background:var(--tm-ico-bg);color:var(--tm-accent);font-size:.9rem;font-weight:800}
.tm-toast-msg{flex:1 1 auto;min-width:0}
.tm-toast-x{flex:none;display:flex;align-items:center;justify-content:center;width:22px;height:22px;padding:0;border:0;border-radius:7px;background:transparent;color:var(--tm-ink);opacity:.45;font-size:.7rem;cursor:pointer}
.tm-toast-x:hover{opacity:1;background:rgba(15,23,42,.07)}
.tm-toast-bar{position:absolute;bottom:0;inset-inline:0;height:3px;background:var(--tm-accent);opacity:.4;transform-origin:left center;animation:tmToastBar var(--tm-ms) linear forwards}
[dir="rtl"] .tm-toast-bar{transform-origin:right center}
.tm-toast.is-out{animation:tmToastOut .24s ease forwards}
@keyframes tmToastIn{from{opacity:0;transform:translateY(-14px) scale(.97)}to{opacity:1;transform:none}}
@keyframes tmToastOut{to{opacity:0;transform:translateY(-8px) scale(.98)}}
@keyframes tmToastBar{from{transform:scaleX(1)}to{transform:scaleX(0)}}
@media(max-width:768px){.tm-toasts{top:62px;inset-inline:12px;width:auto}}
</style>
<div class="tm-toasts" id="tmToasts" aria-live="polite" aria-atomic="false">
    @foreach($toasts as $k => [$msg, $icon, $tone, $ms])
    <div class="tm-toast" data-tm-toast data-tone="{{ $tone }}" data-duration="{{ $ms }}" style="--tm-ms:{{ $ms }}ms;" role="{{ $tone === 'error' ? 'alert' : 'status' }}">
        <span class="tm-toast-ico" aria-hidden="true">{{ $icon }}</span>
        <span class="tm-toast-msg">{{ $msg }}</span>
        <button type="button" class="tm-toast-x" data-tm-toast-close aria-label="{{ __('Close') }}">✕</button>
        <span class="tm-toast-bar" aria-hidden="true"></span>
    </div>
    @endforeach
</div>
<script>
(function(){
var s=document.getElementById('tmToasts');if(!s||s.dataset.tmInit)return;s.dataset.tmInit='1';
var AFTER=5000,arms=[];
s.querySelectorAll('[data-tm-toast]').forEach(function(el){
var timer=null,remaining=AFTER,startedAt=0,armed=false;
var bar=el.querySelector('.tm-toast-bar');
if(bar){bar.style.animation='none';void bar.offsetWidth;bar.style.animation='';bar.style.animationPlayState='paused';el.style.setProperty('--tm-ms',AFTER+'ms');}
el.dataset.duration=String(AFTER);
var dis=function(){if(!el||el.dataset.tmClosing)return;el.dataset.tmClosing='1';if(timer!==null){clearTimeout(timer);timer=null;}el.classList.add('is-out');setTimeout(function(){el.remove();if(!s.querySelector('[data-tm-toast]'))s.remove();},260);};
var arm=function(){if(armed||el.dataset.tmClosing)return;armed=true;startedAt=Date.now();remaining=AFTER;if(bar)bar.style.animationPlayState='running';timer=setTimeout(dis,remaining);};
arms.push(arm);
var hold=function(){if(!armed||timer===null)return;clearTimeout(timer);timer=null;remaining=Math.max(0,remaining-(Date.now()-startedAt));if(bar)bar.style.animationPlayState='paused';};
var res=function(){if(!armed||timer!==null||el.dataset.tmClosing)return;if(bar)bar.style.animationPlayState='running';if(remaining<=0){dis();return;}startedAt=Date.now();timer=setTimeout(dis,remaining);};
el.addEventListener('mouseenter',hold);el.addEventListener('mouseleave',res);el.addEventListener('focusin',hold);el.addEventListener('focusout',res);
var b=el.querySelector('[data-tm-toast-close]');if(b)b.addEventListener('click',function(e){e.preventDefault();e.stopPropagation();dis();});
});
var onFirst=function(){for(var i=0;i<arms.length;i++)arms[i]();window.removeEventListener('pointerdown',onFirst);window.removeEventListener('keydown',onFirst);window.removeEventListener('mousemove',onFirst);window.removeEventListener('wheel',onFirst);window.removeEventListener('touchstart',onFirst);};
window.addEventListener('pointerdown',onFirst);window.addEventListener('keydown',onFirst);window.addEventListener('mousemove',onFirst);window.addEventListener('wheel',onFirst,{passive:true});window.addEventListener('touchstart',onFirst,{passive:true});
})();
</script>
@endif
