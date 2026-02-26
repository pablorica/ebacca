(function () {
  const modal = document.getElementById('sd-video-modal');
  if (!modal) return;

  const content = modal.querySelector('.sd-video-modal__content');

  function openModalWithMp4(src, poster) {
    const html = `
      <div class="sd-video-wrap">
        <video controls autoplay playsinline ${poster ? `poster="${poster}"` : ''}>
          <source src="${src}" type="video/mp4">
        </video>
      </div>
    `;
    content.innerHTML = html;
    modal.setAttribute('aria-hidden', 'false');
    modal.classList.add('is-open');
    document.documentElement.classList.add('sd-modal-open');
  }

  function openModalWithFrame(iframe) {
    const html = `
      <div class="sd-video-wrap">
        ${iframe}
      </div>
    `;
    content.innerHTML = html;
    modal.setAttribute('aria-hidden', 'false');
    modal.classList.add('is-open');
    document.documentElement.classList.add('sd-modal-open');
  }

  function closeModal() {
    modal.setAttribute('aria-hidden', 'true');
    modal.classList.remove('is-open');
    document.documentElement.classList.remove('sd-modal-open');
    content.innerHTML = ''; // stops playback
  }

  // Close handlers
  modal.addEventListener('click', (e) => {
    if (e.target.matches('[data-sd-close]')) closeModal();
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
  });

  //Youtube
  function getYouTubeId(url) {
    if (!url) return '';
    const m = url.match(/(?:v=|\/)([0-9A-Za-z_-]{11})(?:\?|&|$)/);
    return m ? m[1] : '';
  }
  
  function getYTDataFromSlide(slide) {
    const a = slide.querySelector('a.player.player-yt[data-property]');
    if (!a) return null;
  
    const prop = a.getAttribute('data-property') || '';
  
    // Extract videoURL:'...'
    const videoUrlMatch = prop.match(/videoURL\s*:\s*'([^']+)'/);
    const coverMatch    = prop.match(/coverImage\s*:\s*'([^']+)'/);
  
    const videoURL = videoUrlMatch ? videoUrlMatch[1] : '';
    const poster   = coverMatch ? coverMatch[1] : '';
  
    const id = getYouTubeId(videoURL);
    if (!id) return null;
  
    return { id, poster };
  }
  

  // Prevent opening modal when user is swiping the slick carousel
  let startX = 0;
  let startY = 0;
  let moved = false;

  document.addEventListener('pointerdown', (e) => {
    const slide = e.target.closest('.agni-slide');
    if (!slide) return;
    moved = false;
    startX = e.clientX;
    startY = e.clientY;
  });

  document.addEventListener('pointermove', (e) => {
    if (startX === 0 && startY === 0) return;
    if (Math.abs(e.clientX - startX) > 8 || Math.abs(e.clientY - startY) > 8) {
      moved = true;
    }
  });

  document.addEventListener('pointerup', (e) => {
    const slide = e.target.closest('.agni-slide');
    if (!slide) return;
  
    if (moved) return; // keep your swipe protection
  
    // 1) MP4 slide?
    const source = slide.querySelector('.agni-slide__bg-video source[src]');
    if (source) {
      //console.log('MP4 source found:', source.getAttribute('src'));
      const mp4 = source.getAttribute('src');
      const bgVideo = slide.querySelector('.agni-slide__bg-video video');
      const poster = bgVideo ? bgVideo.getAttribute('poster') : '';
      openModalWithMp4(mp4, poster);
      return;
    }
  
    // 2) YouTube background slide?
    const yt = getYTDataFromSlide(slide);
    if (yt) {
      //console.log('YouTube ID found:', yt.id);
      const src = `https://www.youtube.com/embed/${yt.id}?autoplay=1&rel=0&modestbranding=1&playsinline=1`;
      const iframe = `
        <div class="sd-video-embed">
          <iframe
            src="${src}"
            allow="autoplay; encrypted-media; fullscreen; picture-in-picture"
            allowfullscreen
            frameborder="0"
          ></iframe>
        </div>
      `;
      openModalWithFrame(iframe); 
    }
  });

  // Stop background videos autoplaying
  document.addEventListener('DOMContentLoaded', function () {

    document.querySelectorAll('.agni-slide__bg-video video').forEach(function(video) {
      //Add cursor-pointer class to slider
      const slide = video.closest('.agni-slide');
      if (slide) {
        slide.classList.add('cursor-pointer');
      }
      video.removeAttribute('autoplay');
      video.pause();
    });

    // Stop YouTube background players (jquery.mb.YTPlayer)
    if (window.jQuery 
      && window.jQuery.fn 
      && typeof window.jQuery.fn.YTPPause === 'function'
    ) {
      window.jQuery('.agni-slide__bg-video .player.player-yt').each(function () {
        try {
          //console.log('Pausing YT background player');
          const slide = window.jQuery(this).closest('.agni-slide');
          if (slide) {
            slide.addClass('cursor-pointer');
          }
          //This is not working well, but we can stop the video in the backend
          window.jQuery(this).YTPPause();
          
        } catch (e) {}
      });
    }

  });
})();