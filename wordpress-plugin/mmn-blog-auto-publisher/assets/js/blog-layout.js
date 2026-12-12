/**
 * Frontend Interactivity for MMN Blog Posts
 */

document.addEventListener('DOMContentLoaded', function () {
  // 1. Table of Contents Toggle
  const tocToggle = document.querySelector('.mmn-toc-toggle');
  const tocList = document.querySelector('.mmn-toc-list');
  if (tocToggle && tocList) {
    tocToggle.addEventListener('click', function () {
      if (tocList.style.display === 'none') {
        tocList.style.display = 'block';
        tocToggle.innerHTML = '<span class="mmn-toc-icon">▼</span>';
      } else {
        tocList.style.display = 'none';
        tocToggle.innerHTML = '<span class="mmn-toc-icon">▶</span>';
      }
    });
  }

  // 2. Smooth Scrolling with Sticky Header Offset
  const tocLinks = document.querySelectorAll('.mmn-toc-list a[href^="#"]');
  tocLinks.forEach(function (link) {
    link.addEventListener('click', function (e) {
      const targetId = this.getAttribute('href').substring(1);
      const targetEl = document.getElementById(targetId);
      if (targetEl) {
        e.preventDefault();
        const headerOffset = 90;
        const elementPosition = targetEl.getBoundingClientRect().top;
        const offsetPosition = elementPosition + window.pageYOffset - headerOffset;

        window.scrollTo({
          top: offsetPosition,
          behavior: 'smooth',
        });

        // Update URL hash without jumping
        history.pushState(null, null, '#' + targetId);
      }
    });
  });

  // 3. Smooth FAQ Accordion Chevron Rotation & State
  const faqSummaries = document.querySelectorAll('.mmn-faq-card summary, .mmn-faq-btn');
  faqSummaries.forEach(function (summary) {
    summary.addEventListener('click', function () {
      const card = this.closest('.mmn-faq-card');
      if (card) {
        setTimeout(function () {
          if (card.hasAttribute('open') || card.classList.contains('is-open')) {
            card.classList.add('is-open');
          } else {
            card.classList.remove('is-open');
          }
        }, 10);
      }
    });
  });

  // 4. Responsive AI-Based Blog Search Engine
  initAiBlogSearch();
});

function initAiBlogSearch() {
  const isBlogArchive = window.location.pathname.includes('/blog') 
    || document.querySelector('.elementor-widget-loop-grid') 
    || document.querySelector('.mmn-ai-search-wrap')
    || document.body.classList.contains('blog')
    || document.body.classList.contains('archive');

  let wrap = document.getElementById('mmn-ai-search-wrap');

  // If wrap is not present, auto-mount on the blog archive page
  if (!wrap && isBlogArchive) {
    const loopGrid = document.querySelector('.elementor-widget-loop-grid') 
      || document.querySelector('.elementor-posts-container')
      || document.querySelector('main .elementor-element-6e2dfc7')
      || document.querySelector('.elementor-element-af99ba1');

    if (loopGrid) {
      const searchHtml = `
        <div class="mmn-ai-search-wrap" id="mmn-ai-search-wrap">
          <div class="mmn-ai-search-inner">
            <div class="mmn-ai-search-bar">
              <span class="mmn-ai-search-icon">✦</span>
              <input type="text" class="mmn-ai-search-input" id="mmn-ai-search-input" placeholder="Search 100+ maritime guides, IMU-CET, sponsorships, or ask AI..." autocomplete="off">
              <button type="button" class="mmn-ai-search-clear" id="mmn-ai-search-clear" style="display:none;" aria-label="Clear search">✕</button>
              <button type="button" class="mmn-ai-search-submit" id="mmn-ai-search-submit">Search</button>
            </div>
            <div class="mmn-ai-search-pills">
              <span class="mmn-ai-pills-label">⚡ Quick Topics:</span>
              <button type="button" class="mmn-ai-pill" data-query="IMU-CET 2026">IMU-CET 2026</button>
              <button type="button" class="mmn-ai-pill" data-query="DNS Sponsorship">DNS Sponsorship</button>
              <button type="button" class="mmn-ai-pill" data-query="Merchant Navy Salary">Salary Breakdown</button>
              <button type="button" class="mmn-ai-pill" data-query="Eyesight Rules">Eyesight 6/6</button>
              <button type="button" class="mmn-ai-pill" data-query="IALA Buoyage System">IALA Buoyage</button>
              <button type="button" class="mmn-ai-pill" data-query="Duplex Filter">Duplex Filter</button>
              <button type="button" class="mmn-ai-pill" data-query="GP Rating">GP Rating</button>
            </div>
          </div>
          <div class="mmn-ai-results-panel" id="mmn-ai-results-panel" style="display:none;">
            <div class="mmn-ai-results-head">
              <div class="mmn-ai-results-title">
                <span class="mmn-ai-results-badge">✦ MMN AI Search</span>
                <span class="mmn-ai-results-count" id="mmn-ai-results-count"></span>
              </div>
              <button type="button" class="mmn-ai-results-close" id="mmn-ai-results-close">✕</button>
            </div>
            <div class="mmn-ai-answer-card" id="mmn-ai-answer-card" style="display:none;">
              <div class="mmn-ai-answer-header">
                <span class="mmn-ai-sparkle">✦</span>
                <b>AI Direct Overview</b>
              </div>
              <p class="mmn-ai-answer-text" id="mmn-ai-answer-text"></p>
            </div>
            <div class="mmn-ai-articles-grid" id="mmn-ai-articles-grid"></div>
          </div>
        </div>
      `;

      if (loopGrid.classList.contains('elementor-element-af99ba1')) {
        loopGrid.insertAdjacentHTML('afterend', searchHtml);
      } else {
        loopGrid.insertAdjacentHTML('beforebegin', searchHtml);
      }
      wrap = document.getElementById('mmn-ai-search-wrap');
    }
  }

  if (!wrap) return;

  const input = document.getElementById('mmn-ai-search-input');
  const clearBtn = document.getElementById('mmn-ai-search-clear');
  const submitBtn = document.getElementById('mmn-ai-search-submit');
  const panel = document.getElementById('mmn-ai-results-panel');
  const countEl = document.getElementById('mmn-ai-results-count');
  const answerCard = document.getElementById('mmn-ai-answer-card');
  const answerText = document.getElementById('mmn-ai-answer-text');
  const grid = document.getElementById('mmn-ai-articles-grid');
  const closeBtn = document.getElementById('mmn-ai-results-close');
  const pills = wrap.querySelectorAll('.mmn-ai-pill');

  let debounceTimer = null;
  const ajaxUrl = (typeof mmnAiSearch !== 'undefined' && mmnAiSearch.ajax_url) 
    ? mmnAiSearch.ajax_url 
    : '/wp-admin/admin-ajax.php';

  function doSearch(query) {
    const q = (query || input.value || '').trim();
    if (!q || q.length < 2) {
      panel.style.display = 'none';
      return;
    }

    submitBtn.textContent = 'Searching...';
    grid.innerHTML = '<div style="padding:24px;text-align:center;color:#64748b;grid-column:1/-1;">Searching 100+ maritime guides & synthesizing AI answer...</div>';
    panel.style.display = 'block';

    const params = new URLSearchParams();
    params.append('action', 'mmn_ai_blog_search');
    params.append('q', q);

    fetch(ajaxUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: params.toString(),
    })
      .then((res) => res.json())
      .then((res) => {
        submitBtn.textContent = 'Search';
        if (!res || !res.success || !res.data) {
          grid.innerHTML = '<div style="padding:24px;text-align:center;color:#64748b;grid-column:1/-1;">No matching articles found. Try another topic above.</div>';
          return;
        }

        const data = res.data;
        countEl.textContent = `${data.count || 0} Guide${data.count === 1 ? '' : 's'} Found`;

        // Render AI Direct Overview
        if (data.ai_answer) {
          answerText.textContent = data.ai_answer;
          answerCard.style.display = 'block';
        } else {
          answerCard.style.display = 'none';
        }

        // Render Articles Grid
        if (Array.isArray(data.results) && data.results.length > 0) {
          let cardsHtml = '';
          data.results.forEach((art) => {
            const thumb = art.thumbnail || 'https://mymerchantnavy.com/wp-content/uploads/2026/02/mmn-maritime-default.jpg';
            cardsHtml += `
              <a href="${art.url}" class="mmn-ai-card">
                <img src="${thumb}" alt="${escapeHtml(art.title)}" class="mmn-ai-card-img" loading="lazy" onerror="this.style.display='none'">
                <span class="mmn-ai-card-cat">${escapeHtml(art.category || 'Maritime Guide')}</span>
                <h4 class="mmn-ai-card-title">${escapeHtml(art.title)}</h4>
                <p class="mmn-ai-card-summary">${escapeHtml(art.summary || '')}</p>
                <span class="mmn-ai-card-action">Read Full Guide →</span>
              </a>
            `;
          });
          grid.innerHTML = cardsHtml;
        } else {
          grid.innerHTML = '<div style="padding:24px;text-align:center;color:#64748b;grid-column:1/-1;">No articles matched this query. Check our quick topic pills above!</div>';
        }
      })
      .catch(() => {
        submitBtn.textContent = 'Search';
        grid.innerHTML = '<div style="padding:20px;text-align:center;color:#ef4444;grid-column:1/-1;">Unable to load search results right now. Please try again.</div>';
      });
  }

  function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str || '';
    return div.innerHTML;
  }

  // Input listeners
  input.addEventListener('input', function () {
    if (this.value.trim().length > 0) {
      clearBtn.style.display = 'flex';
    } else {
      clearBtn.style.display = 'none';
      panel.style.display = 'none';
    }

    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => {
      if (input.value.trim().length >= 2) {
        doSearch();
      }
    }, 320);
  });

  input.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      clearTimeout(debounceTimer);
      doSearch();
    }
    if (e.key === 'Escape') {
      panel.style.display = 'none';
    }
  });

  submitBtn.addEventListener('click', function () {
    doSearch();
  });

  clearBtn.addEventListener('click', function () {
    input.value = '';
    clearBtn.style.display = 'none';
    panel.style.display = 'none';
    input.focus();
  });

  closeBtn.addEventListener('click', function () {
    panel.style.display = 'none';
  });

  // Pills click
  pills.forEach((p) => {
    p.addEventListener('click', function () {
      const query = this.getAttribute('data-query');
      input.value = query;
      clearBtn.style.display = 'flex';
      doSearch(query);
    });
  });

  // Close when clicking outside
  document.addEventListener('click', function (e) {
    if (!wrap.contains(e.target)) {
      panel.style.display = 'none';
    }
  });
}

