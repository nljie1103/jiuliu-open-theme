'use strict';
(() => {
  const doc = document;
  const root = doc.documentElement;
  const config = window.JLTheme || {};
  const darkKey = config.darkStorageKey || 'jl-theme-dark';
  const saved = localStorage.getItem(darkKey);
  if (saved === '1' || (saved === null && config.darkDefault)) root.classList.add('jl-dark');

  doc.querySelector('[data-jl-dark]')?.addEventListener('click', () => {
    root.classList.toggle('jl-dark');
    localStorage.setItem(darkKey, root.classList.contains('jl-dark') ? '1' : '0');
  });

  const searchPanel = doc.querySelector('.jl-search-panel');
  doc.querySelector('[data-jl-search]')?.addEventListener('click', () => {
    if (!searchPanel) return;
    searchPanel.hidden = !searchPanel.hidden;
    if (!searchPanel.hidden) searchPanel.querySelector('input')?.focus();
  });

  const menuButton = doc.querySelector('.jl-menu-toggle');
  const nav = doc.querySelector('.jl-nav');
  menuButton?.addEventListener('click', () => {
    const open = nav?.classList.toggle('is-open') || false;
    menuButton.setAttribute('aria-expanded', open ? 'true' : 'false');
  });

  const slider = doc.querySelector('[data-jl-slider]');
  if (slider) {
    const slides = [...slider.querySelectorAll('.jl-hero__slide')];
    const dots = [...slider.querySelectorAll('.jl-hero__dots button')];
    let index = 0;
    let timer = null;
    const show = (next) => {
      index = (next + slides.length) % slides.length;
      slides.forEach((el, i) => el.classList.toggle('is-active', i === index));
      dots.forEach((el, i) => el.classList.toggle('is-active', i === index));
    };
    const start = () => {
      if (slides.length < 2) return;
      clearInterval(timer);
      timer = setInterval(() => show(index + 1), Number(config.sliderInterval || 6000));
    };
    dots.forEach((dot, i) => dot.addEventListener('click', () => { show(i); start(); }));
    slider.addEventListener('mouseenter', () => clearInterval(timer));
    slider.addEventListener('mouseleave', start);
    start();
  }

  const setMessage = (origin, message, success = false) => {
    const scope = origin.closest('.jl-paywall,.jl-downloads,.jl-cart,.jl-membership-plans,.jl-poll,.jl-inline-action,.jl-card') || origin.parentElement;
    const target = scope?.querySelector('.jl-action-message');
    if (target) {
      target.textContent = message;
      target.classList.toggle('is-success', success);
      target.classList.toggle('is-error', !success);
    }
  };

  const request = async (action, data = {}) => {
    const body = new URLSearchParams({ action, nonce: config.nonce || '', ...data });
    const response = await fetch(config.ajaxUrl, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: body.toString(),
    });
    const json = await response.json().catch(() => null);
    if (!json) throw new Error(config.messages?.networkError || '请求失败');
    if (!json.success) throw new Error(json.data?.message || '操作失败');
    return json.data;
  };

  const withBusy = async (button, callback) => {
    if (button.disabled) return;
    const old = button.textContent;
    button.disabled = true;
    button.textContent = config.messages?.working || '正在处理…';
    try { await callback(); } finally {
      const finalText = button.dataset.finalText;
      const finalDisabled = button.dataset.finalDisabled === '1';
      button.disabled = finalDisabled;
      button.textContent = finalText || old;
      delete button.dataset.finalText;
      delete button.dataset.finalDisabled;
    }
  };


  const paymentModal = doc.querySelector('[data-jl-payment-modal]');
  let paymentPollTimer = null;
  const closePaymentModal = () => {
    if (paymentPollTimer) window.clearInterval(paymentPollTimer);
    paymentPollTimer = null;
    if (paymentModal) paymentModal.hidden = true;
  };
  const pollOrder = (orderId) => {
    if (!orderId) return;
    if (paymentPollTimer) window.clearInterval(paymentPollTimer);
    let checks = 0;
    paymentPollTimer = window.setInterval(async () => {
      checks += 1;
      try {
        const result = await request('jl_order_status', { order_id: String(orderId) });
        const status = result.data?.status;
        if (['paid', 'completed'].includes(status)) {
          closePaymentModal();
          window.location.reload();
        } else if (['closed', 'refunded'].includes(status) || checks >= 200) {
          closePaymentModal();
        }
      } catch (_) {
        if (checks >= 200) closePaymentModal();
      }
    }, 3000);
  };
  const showQrPayment = (code, orderId) => {
    if (!paymentModal) throw new Error('付款二维码弹窗未加载。');
    const target = paymentModal.querySelector('[data-jl-payment-qr]');
    const text = paymentModal.querySelector('[data-jl-payment-code]');
    target.replaceChildren();
    if (typeof window.QRCode === 'function') {
      new window.QRCode(target, { text: code, width: 240, height: 240, correctLevel: window.QRCode.CorrectLevel?.M });
    } else {
      target.textContent = '二维码组件未加载。';
    }
    text.textContent = code;
    paymentModal.hidden = false;
    pollOrder(orderId);
  };
  const handlePaymentResult = (result, fallbackOrderId = 0) => {
    const payload = result?.data?.payment || result?.data || {};
    const order = result?.data?.order || {};
    const orderId = Number(order.id || fallbackOrderId || 0);
    if (payload.checkout_url) {
      window.location.assign(payload.checkout_url);
      return true;
    }
    if (payload.qr_code) {
      showQrPayment(payload.qr_code, orderId);
      return true;
    }
    return false;
  };

  doc.addEventListener('click', (event) => {
    const button = event.target.closest('button');
    if (!button) return;

    if (button.matches('[data-jl-signin]')) {
      withBusy(button, async () => {
        try { const result = await request('jl_daily_signin'); setMessage(button, result.message, true); button.dataset.finalText = '今日已签到'; button.dataset.finalDisabled = '1'; }
        catch (error) { setMessage(button, error.message); }
      });
    }

    if (button.matches('[data-jl-buy]')) {
      withBusy(button, async () => {
        try {
          const result = await request('jl_create_and_pay_order', {
            object_type: button.dataset.objectType,
            object_id: button.dataset.objectId,
            quantity: button.dataset.quantity || '1',
            pay_method: button.dataset.pay || 'balance',
          });
          setMessage(button, result.message, true);
          if (!handlePaymentResult(result)) window.setTimeout(() => window.location.reload(), 600);
        } catch (error) { setMessage(button, error.message); }
      });
    }

    if (button.matches('[data-jl-pay-order]')) {
      withBusy(button, async () => {
        try {
          const result = await request('jl_pay_existing_order', { order_id: button.dataset.orderId, pay_method: button.dataset.pay || 'balance' });
          setMessage(button, result.message, true);
          if (!handlePaymentResult(result, Number(button.dataset.orderId))) window.location.reload();
        } catch (error) { setMessage(button, error.message); }
      });
    }

    if (button.matches('[data-jl-close-order]')) {
      withBusy(button, async () => {
        try { const result = await request('jl_close_order', { order_id: button.dataset.orderId }); setMessage(button, result.message, true); window.location.reload(); }
        catch (error) { setMessage(button, error.message); }
      });
    }

    if (button.matches('[data-jl-download]')) {
      withBusy(button, async () => {
        try { const result = await request('jl_request_download', { post_id: button.dataset.postId, index: button.dataset.index }); setMessage(button, result.message, true); window.location.assign(result.data.url); }
        catch (error) { setMessage(button, error.message); }
      });
    }

    if (button.matches('[data-jl-favorite]')) {
      withBusy(button, async () => {
        try { const result = await request('jl_toggle_favorite', { object_type: button.dataset.objectType, object_id: button.dataset.objectId }); button.textContent = result.data ? '取消收藏' : '收藏'; }
        catch (error) { window.alert(error.message); }
      });
    }

    if (button.matches('[data-jl-follow]')) {
      withBusy(button, async () => {
        try { const result = await request('jl_toggle_follow', { user_id: button.dataset.userId }); button.textContent = result.data ? '取消关注' : '关注'; }
        catch (error) { window.alert(error.message); }
      });
    }

    if (button.matches('[data-jl-poll]')) {
      withBusy(button, async () => {
        try { const result = await request('jl_poll_vote', { post_id: button.closest('.jl-poll').dataset.postId, option: button.dataset.option }); setMessage(button, result.message, true); window.location.reload(); }
        catch (error) { setMessage(button, error.message); }
      });
    }

    if (button.matches('[data-jl-cart-add]')) {
      withBusy(button, async () => {
        try { const result = await request('jl_cart_update', { product_id: button.dataset.productId, quantity: button.dataset.quantity || '1' }); setMessage(button, result.message, true); }
        catch (error) { setMessage(button, error.message); }
      });
    }

    if (button.matches('[data-jl-cart-remove]')) {
      withBusy(button, async () => {
        try { await request('jl_cart_update', { product_id: button.dataset.productId, quantity: '0' }); window.location.reload(); }
        catch (error) { setMessage(button, error.message); }
      });
    }

    if (button.matches('[data-jl-refund]')) {
      if (!window.confirm(config.messages?.confirmRefund || '确认申请退款吗？')) return;
      withBusy(button, async () => {
        const reason = window.prompt('请填写退款原因：', '') || '';
        try { const result = await request('jl_request_refund', { order_id: button.dataset.orderId, reason }); setMessage(button, result.message, true); window.location.reload(); }
        catch (error) { setMessage(button, error.message); }
      });
    }

    if (button.matches('[data-jl-notifications-read]')) {
      withBusy(button, async () => {
        try { await request('jl_mark_notifications_read'); window.location.reload(); }
        catch (error) { setMessage(button, error.message); }
      });
    }

    if (button.matches('[data-jl-moderate]')) {
      withBusy(button, async () => {
        try { await request('jl_forum_moderate', { post_id: button.dataset.postId, moderation: button.dataset.jlModerate }); window.location.reload(); }
        catch (error) { window.alert(error.message); }
      });
    }


    if (button.matches('[data-jl-adopt]')) {
      if (!window.confirm('确认采纳这个回答吗？悬赏积分将立即发放，且不可重复采纳。')) return;
      withBusy(button, async () => {
        try { const result=await request('jl_adopt_answer',{post_id:button.dataset.postId,comment_id:button.dataset.commentId}); setMessage(button,result.message,true); window.location.reload(); }
        catch(error){ setMessage(button,error.message); }
      });
    }


    if (button.matches('[data-jl-unbind-social]')) {
      if (!window.confirm('确认解绑这个登录方式吗？')) return;
      withBusy(button, async () => {
        try { const result = await request('jl_unbind_social', { provider: button.dataset.provider }); setMessage(button, result.message, true); window.location.reload(); }
        catch (error) { setMessage(button, error.message); }
      });
    }

    if (button.matches('[data-jl-payment-close]')) closePaymentModal();
  });

  doc.querySelectorAll('[data-jl-cart-quantity]').forEach((input) => {
    input.addEventListener('change', async () => {
      try { await request('jl_cart_update', { product_id: input.dataset.productId, quantity: input.value }); window.location.reload(); }
      catch (error) { window.alert(error.message); }
    });
  });



  doc.querySelector('[data-jl-back-top]')?.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
  const backTop = doc.querySelector('[data-jl-back-top]');
  if (backTop) window.addEventListener('scroll', () => backTop.classList.toggle('is-visible', window.scrollY > 500), { passive: true });

  window.addEventListener('message', (event) => {
    if (event.origin !== window.location.origin || event.data?.type !== 'jl-theme-preview') return;
    const settings = event.data.settings || {};
    const map = {
      accent_color: '--jl-accent', accent_color_2: '--jl-accent-2', body_bg: '--jl-bg', card_bg: '--jl-card',
      text_color: '--jl-text', border_color: '--jl-line', card_radius: '--jl-radius', max_width: '--jl-max-width',
      sidebar_width: '--jl-sidebar-width', header_height: '--jl-header-height', logo_width: '--jl-logo-width', base_font_size: 'font-size',
    };
    Object.entries(settings).forEach(([key, val]) => {
      if (!map[key]) return;
      const unit = ['card_radius','max_width','sidebar_width','header_height','logo_width','base_font_size'].includes(key) ? 'px' : '';
      root.style.setProperty(map[key], `${val}${unit}`);
    });
  });

  doc.querySelector('[data-jl-private-form]')?.addEventListener('submit', async (event) => {
    event.preventDefault(); const form=event.currentTarget,button=form.querySelector('button[type=submit]');
    await withBusy(button,async()=>{const data=Object.fromEntries(new FormData(form).entries());try{const result=await request('jl_send_private',data);setMessage(form,result.message,true);form.querySelector('textarea').value='';window.setTimeout(()=>window.location.reload(),350)}catch(error){setMessage(form,error.message)}});
  });

  doc.querySelectorAll('[data-jl-after-sale-form]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const button = form.querySelector('button[type=submit]');
      await withBusy(button, async () => {
        const data = Object.fromEntries(new FormData(form).entries());
        try { const result = await request('jl_request_after_sale', data); setMessage(form, result.message, true); window.setTimeout(() => window.location.reload(), 400); }
        catch (error) { setMessage(form, error.message); }
      });
    });
  });

  doc.querySelector('[data-jl-checkout]')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    const button = form.querySelector('button[type=submit]');
    await withBusy(button, async () => {
      const data = Object.fromEntries(new FormData(form).entries());
      try {
        const result = await request('jl_cart_checkout', data);
        setMessage(form, result.message, true);
        if (!handlePaymentResult(result)) window.location.assign(config.cartUrl || '/cart/');
      } catch (error) { setMessage(form, error.message); }
    });
  });

  doc.querySelectorAll('[data-jl-invoice-form]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const button = form.querySelector('button[type=submit]');
      await withBusy(button, async () => {
        try { const result = await request('jl_request_invoice', Object.fromEntries(new FormData(form).entries())); setMessage(form, result.message, true); button.dataset.finalText = '已提交'; button.dataset.finalDisabled = '1'; }
        catch (error) { setMessage(form, error.message); }
      });
    });
  });

  doc.querySelector('[data-jl-withdrawal]')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    const button = form.querySelector('button[type=submit]');
    await withBusy(button, async () => {
      try { const result = await request('jl_request_withdrawal', Object.fromEntries(new FormData(form).entries())); setMessage(form, result.message, true); form.reset(); }
      catch (error) { setMessage(form, error.message); }
    });
  });

  paymentModal?.addEventListener('click', (event) => { if (event.target === paymentModal) closePaymentModal(); });
  doc.addEventListener('keydown', (event) => { if (event.key === 'Escape' && paymentModal && !paymentModal.hidden) closePaymentModal(); });
})();
