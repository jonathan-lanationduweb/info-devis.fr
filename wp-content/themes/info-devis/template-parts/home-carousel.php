<?php
/**
 * Carousel métiers de l'accueil — COMPOSITION des métiers réels (taxonomie).
 * Piloté par info-devis-core : idc_carousel_settings() + idc_carousel_metiers().
 * Autonome (markup + CSS + JS) → réutilisable tel quel par l'aperçu admin.
 *
 * Rendu uniquement si la section est active ET au moins un métier éligible.
 */
if (!defined('ABSPATH') || !function_exists('idc_carousel_settings')) {
    return;
}
$cfg   = idc_carousel_settings();
$cards = idc_carousel_metiers();
if (empty($cfg['active']) || !$cards) {
    return;
}
$uid = 'idc-carousel-' . wp_rand(1000, 9999);
$fallback_img = IDV_THEME_URI . '/assets/images/metier.png';
?>
<section class="idc-carousel-section py-24 bg-surface-container-low" aria-label="Nos métiers">
  <div class="max-w-7xl mx-auto px-6">
    <div class="flex items-end justify-between mb-10 flex-wrap gap-4">
      <div>
        <?php if ($cfg['kicker']) : ?><span class="font-label text-xs uppercase tracking-widest text-primary font-bold mb-3 block"><?php echo esc_html($cfg['kicker']); ?></span><?php endif; ?>
        <h2 class="font-headline text-4xl md:text-5xl text-on-background"><?php echo esc_html($cfg['title']); ?></h2>
        <?php if ($cfg['subtitle']) : ?><p class="mt-3 text-on-surface-variant max-w-2xl"><?php echo esc_html($cfg['subtitle']); ?></p><?php endif; ?>
      </div>
      <?php if (!empty($cfg['cta_label'])) : ?>
        <a href="<?php echo esc_url(str_starts_with((string) $cfg['cta_url'], 'http') ? $cfg['cta_url'] : home_url((string) $cfg['cta_url'])); ?>"
           class="text-primary font-bold whitespace-nowrap hover:underline"><?php echo esc_html($cfg['cta_label']); ?> →</a>
      <?php endif; ?>
    </div>

    <div class="idc-carousel" id="<?php echo esc_attr($uid); ?>"
         style="--cds:<?php echo (int) $cfg['cards_desktop']; ?>;--ctb:<?php echo (int) $cfg['cards_tablet']; ?>;--cmb:<?php echo (int) $cfg['cards_mobile']; ?>;--gap:<?php echo (int) $cfg['gap']; ?>px;"
         data-loop="<?php echo (int) !empty($cfg['loop']); ?>" data-swipe="<?php echo (int) !empty($cfg['swipe']); ?>"
         data-autoplay="<?php echo (int) !empty($cfg['autoplay']); ?>" data-speed="<?php echo (int) $cfg['autoplay_speed']; ?>">
      <div class="idc-carousel__viewport">
        <ul class="idc-carousel__track" role="list">
          <?php foreach ($cards as $c) : ?>
            <li class="idc-carousel__slide">
              <a class="idc-carousel__card" href="<?php echo esc_url($c['url']); ?>">
                <div class="idc-carousel__media">
                  <img src="<?php echo esc_url($c['image'] ?: $fallback_img); ?>" alt="<?php echo esc_attr($c['title']); ?>" loading="lazy"
                       onerror="this.src='<?php echo esc_js($fallback_img); ?>'">
                </div>
                <div class="idc-carousel__body">
                  <h3 class="idc-carousel__title">
                    <?php echo $c['icon'] ? '<span class="material-symbols-outlined idc-carousel__icon">' . esc_html($c['icon']) . '</span>' : ''; ?>
                    <?php echo esc_html($c['name']); ?>
                  </h3>
                  <?php if ($c['texte']) : ?><p class="idc-carousel__text"><?php echo esc_html(mb_substr(wp_strip_all_tags($c['texte']), 0, 90)); ?></p><?php endif; ?>
                </div>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
      <?php if (!empty($cfg['arrows'])) : ?>
        <button class="idc-carousel__arrow idc-carousel__arrow--prev" aria-label="Précédent" type="button">‹</button>
        <button class="idc-carousel__arrow idc-carousel__arrow--next" aria-label="Suivant" type="button">›</button>
      <?php endif; ?>
      <?php if (!empty($cfg['pagination'])) : ?><div class="idc-carousel__dots" role="tablist" aria-label="Pagination"></div><?php endif; ?>
    </div>
  </div>
</section>

<style>
.idc-carousel{position:relative}
.idc-carousel__viewport{overflow:hidden}
.idc-carousel__track{display:flex;gap:var(--gap);margin:0;padding:0;list-style:none;transition:transform .45s cubic-bezier(.4,0,.2,1);will-change:transform}
.idc-carousel__slide{flex:0 0 calc((100% - (var(--cds) - 1) * var(--gap)) / var(--cds));box-sizing:border-box}
.idc-carousel__card{display:flex;flex-direction:column;height:100%;background:#fff;border:1px solid rgba(0,0,0,.06);border-radius:1rem;overflow:hidden;text-decoration:none;color:inherit;transition:transform .25s,box-shadow .25s}
.idc-carousel__card:hover{transform:translateY(-4px);box-shadow:0 12px 28px rgba(0,0,0,.10)}
.idc-carousel__media{aspect-ratio:16/10;overflow:hidden;background:#f3f4f6}
.idc-carousel__media img{width:100%;height:100%;object-fit:cover;transition:transform .5s}
.idc-carousel__card:hover .idc-carousel__media img{transform:scale(1.05)}
.idc-carousel__body{padding:1rem 1.15rem 1.25rem}
.idc-carousel__title{display:flex;align-items:center;gap:.4rem;font-weight:700;font-size:1.05rem;margin:0 0 .35rem;color:#1f2937}
.idc-carousel__icon{font-size:20px;color:#207752}
.idc-carousel__text{margin:0;font-size:.85rem;color:#6b7280;line-height:1.45}
.idc-carousel__arrow{position:absolute;top:38%;transform:translateY(-50%);width:44px;height:44px;border-radius:50%;border:1px solid rgba(0,0,0,.08);background:#fff;color:#207752;font-size:26px;line-height:1;cursor:pointer;box-shadow:0 4px 14px rgba(0,0,0,.10);z-index:2;display:flex;align-items:center;justify-content:center}
.idc-carousel__arrow--prev{left:-14px}.idc-carousel__arrow--next{right:-14px}
.idc-carousel__arrow[disabled]{opacity:.35;cursor:default}
.idc-carousel__dots{display:flex;justify-content:center;gap:.5rem;margin-top:1.5rem}
.idc-carousel__dots button{width:9px;height:9px;border-radius:50%;border:none;background:rgba(0,0,0,.18);cursor:pointer;padding:0}
.idc-carousel__dots button[aria-selected="true"]{background:#207752;width:22px;border-radius:5px}
@media(max-width:1023px){.idc-carousel__slide{flex-basis:calc((100% - (var(--ctb) - 1) * var(--gap)) / var(--ctb))}}
@media(max-width:639px){.idc-carousel__slide{flex-basis:calc((100% - (var(--cmb) - 1) * var(--gap)) / var(--cmb))}.idc-carousel__arrow--prev{left:2px}.idc-carousel__arrow--next{right:2px}}
</style>

<script>
(function(){
  var root=document.getElementById('<?php echo esc_js($uid); ?>'); if(!root)return;
  var track=root.querySelector('.idc-carousel__track'), slides=Array.prototype.slice.call(root.querySelectorAll('.idc-carousel__slide'));
  var prev=root.querySelector('.idc-carousel__arrow--prev'), next=root.querySelector('.idc-carousel__arrow--next'), dots=root.querySelector('.idc-carousel__dots');
  var loop=root.dataset.loop==='1', swipe=root.dataset.swipe==='1', autoplay=root.dataset.autoplay==='1', speed=parseInt(root.dataset.speed,10)||5000;
  var index=0, timer=null;
  function perView(){var w=window.innerWidth;var cs=getComputedStyle(root);var v=w<=639?cs.getPropertyValue('--cmb'):w<=1023?cs.getPropertyValue('--ctb'):cs.getPropertyValue('--cds');return Math.max(1,parseInt(v,10)||1);}
  function maxIndex(){return Math.max(0, slides.length - perView());}
  function go(i){var m=maxIndex();if(i<0)i=loop?m:0;if(i>m)i=loop?0:m;index=i;var slide=slides[0];if(!slide)return;var step=slide.getBoundingClientRect().width+parseFloat(getComputedStyle(track).gap||0);track.style.transform='translateX(-'+(index*step)+'px)';update();}
  function update(){var m=maxIndex();if(prev&&!loop)prev.disabled=index<=0;if(next&&!loop)next.disabled=index>=m;if(dots){dots.querySelectorAll('button').forEach(function(b,bi){b.setAttribute('aria-selected',bi===index?'true':'false');});}}
  function buildDots(){if(!dots)return;dots.innerHTML='';for(var i=0;i<=maxIndex();i++){(function(i){var b=document.createElement('button');b.type='button';b.setAttribute('role','tab');b.addEventListener('click',function(){go(i);rearm();});dots.appendChild(b);})(i);}}
  if(prev)prev.addEventListener('click',function(){go(index-1);rearm();});
  if(next)next.addEventListener('click',function(){go(index+1);rearm();});
  if(swipe){var sx=0,dx=0,down=false;track.addEventListener('touchstart',function(e){down=true;sx=e.touches[0].clientX;dx=0;},{passive:true});track.addEventListener('touchmove',function(e){if(down)dx=e.touches[0].clientX-sx;},{passive:true});track.addEventListener('touchend',function(){if(down&&Math.abs(dx)>40){go(index+(dx<0?1:-1));rearm();}down=false;});}
  function rearm(){if(!autoplay)return;clearInterval(timer);timer=setInterval(function(){go(index+1);},speed);}
  root.addEventListener('keydown',function(e){if(e.key==='ArrowLeft'){go(index-1);rearm();}if(e.key==='ArrowRight'){go(index+1);rearm();}});
  window.addEventListener('resize',function(){buildDots();go(Math.min(index,maxIndex()));});
  buildDots();go(0);rearm();
})();
</script>
