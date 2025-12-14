/**
 * Mist & Bliss Cafe - Interactive Enhancement System
 * Adds smooth animations, transitions, and interactive features
 */

// ========================================
// PAGE LOAD & INITIALIZATION
// ========================================
document.addEventListener('DOMContentLoaded', function() {
  initializePageAnimations();
  initializeFormEnhancements();
  initializeTableInteractions();
  initializeTooltips();
  initializeScrollAnimations();
  initializeCounters();
  initializeNotifications();
  initializeFilterButtons();
  initializeSelectEnhancements();
});

// ========================================
// PAGE ANIMATIONS
// ========================================
function initializePageAnimations() {
  // Fade in main content
  const container = document.querySelector('.container');
  if (container) {
    container.style.opacity = '0';
    container.style.transform = 'translateY(20px)';
    setTimeout(() => {
      container.style.transition = 'all 0.6s cubic-bezier(0.4, 0, 0.2, 1)';
      container.style.opacity = '1';
      container.style.transform = 'translateY(0)';
    }, 100);
  }

  // Animate headings
  document.querySelectorAll('h1, h2').forEach((heading, index) => {
    heading.style.opacity = '0';
    heading.style.transform = 'translateX(-30px)';
    setTimeout(() => {
      heading.style.transition = 'all 0.5s cubic-bezier(0.4, 0, 0.2, 1)';
      heading.style.opacity = '1';
      heading.style.transform = 'translateX(0)';
    }, 150 + (index * 100));
  });

  // Animate cards on load
  document.querySelectorAll('.card, .order-card').forEach((card, index) => {
    card.style.opacity = '0';
    card.style.transform = 'translateY(30px)';
    setTimeout(() => {
      card.style.transition = 'all 0.5s cubic-bezier(0.4, 0, 0.2, 1)';
      card.style.opacity = '1';
      card.style.transform = 'translateY(0)';
    }, 200 + (index * 80));
  });
}

// ========================================
// FORM ENHANCEMENTS
// ========================================
function initializeFormEnhancements() {
  // Focus effects on inputs
  document.querySelectorAll('input, textarea, select').forEach(input => {
    input.addEventListener('focus', function() {
      this.style.transition = 'all 0.3s ease';
      this.style.boxShadow = '0 0 0 3px rgba(212, 165, 116, 0.1), 0 0 8px rgba(212, 165, 116, 0.3)';
      this.style.borderColor = '#D4A574';
    });

    input.addEventListener('blur', function() {
      this.style.boxShadow = '0 2px 4px rgba(0, 0, 0, 0.08)';
      this.style.borderColor = '#E5DDD0';
    });

    // Add floating label effect for inputs with placeholders
    if (this.placeholder && input.tagName === 'INPUT' && input.type !== 'hidden' && input.type !== 'checkbox') {
      input.addEventListener('input', function() {
        this.style.backgroundColor = this.value ? '#FFFFFF' : '#FFFCF7';
      });
    }
  });

  // Form submission animation
  document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', function(e) {
      const submitBtn = this.querySelector('button[type="submit"]');
      if (submitBtn) {
        submitBtn.style.transition = 'all 0.3s ease';
        submitBtn.style.transform = 'scale(0.95)';
        setTimeout(() => {
          submitBtn.style.transform = 'scale(1)';
        }, 150);
      }
    });
  });
}

// ========================================
// TABLE INTERACTIONS
// ========================================
function initializeTableInteractions() {
  // Hover effects on table rows
  document.querySelectorAll('table tbody tr').forEach(row => {
    row.style.transition = 'all 0.3s cubic-bezier(0.4, 0, 0.2, 1)';
    
    row.addEventListener('mouseenter', function() {
      this.style.backgroundColor = '#FBF8F2';
      this.style.boxShadow = '0 4px 12px rgba(93, 62, 31, 0.08)';
      this.style.transform = 'translateX(4px)';
    });

    row.addEventListener('mouseleave', function() {
      this.style.backgroundColor = 'transparent';
      this.style.boxShadow = 'none';
      this.style.transform = 'translateX(0)';
    });
  });

  // Expand/collapse order details
  document.querySelectorAll('.order-row-detail').forEach(detailRow => {
    const toggleBtn = document.createElement('button');
    toggleBtn.textContent = '📋';
    toggleBtn.style.cssText = `
      background: none;
      border: none;
      cursor: pointer;
      font-size: 1.2rem;
      padding: 0.5rem;
      transition: transform 0.3s ease;
    `;
    
    detailRow.style.display = 'none';
    detailRow.style.opacity = '0';
    detailRow.style.maxHeight = '0';
    detailRow.style.overflow = 'hidden';
    detailRow.style.transition = 'all 0.4s cubic-bezier(0.4, 0, 0.2, 1)';
  });
}

// ========================================
// TOOLTIPS
// ========================================
function initializeTooltips() {
  document.querySelectorAll('[data-tooltip]').forEach(element => {
    element.style.position = 'relative';
    element.style.cursor = 'help';

    element.addEventListener('mouseenter', function() {
      const tooltip = document.createElement('div');
      tooltip.textContent = this.getAttribute('data-tooltip');
      tooltip.style.cssText = `
        position: absolute;
        background: #5D3E1F;
        color: white;
        padding: 0.5rem 1rem;
        border-radius: 8px;
        font-size: 0.85rem;
        white-space: nowrap;
        z-index: 1000;
        bottom: 120%;
        left: 50%;
        transform: translateX(-50%) translateY(-8px);
        opacity: 0;
        pointer-events: none;
        transition: all 0.3s ease;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
      `;
      this.appendChild(tooltip);
      
      setTimeout(() => {
        tooltip.style.opacity = '1';
        tooltip.style.transform = 'translateX(-50%) translateY(0)';
      }, 10);
    });

    element.addEventListener('mouseleave', function() {
      const tooltip = this.querySelector('[data-tooltip-item]');
      if (tooltip) tooltip.remove();
    });
  });
}

// ========================================
// SCROLL ANIMATIONS
// ========================================
function initializeScrollAnimations() {
  const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.style.animation = 'fadeInUp 0.6s cubic-bezier(0.4, 0, 0.2, 1) forwards';
        observer.unobserve(entry.target);
      }
    });
  }, {
    threshold: 0.1,
    rootMargin: '0px 0px -50px 0px'
  });

  // Add CSS animation to document
  if (!document.getElementById('scroll-animations-css')) {
    const style = document.createElement('style');
    style.id = 'scroll-animations-css';
    style.textContent = `
      @keyframes fadeInUp {
        from {
          opacity: 0;
          transform: translateY(30px);
        }
        to {
          opacity: 1;
          transform: translateY(0);
        }
      }
    `;
    document.head.appendChild(style);
  }

  document.querySelectorAll('.card, .order-card, .order-item, table tr').forEach(el => {
    observer.observe(el);
  });
}

// ========================================
// ANIMATED COUNTERS
// ========================================
function initializeCounters() {
  function animateValue(element, start, end, duration) {
    const range = end - start;
    const increment = range / (duration / 16);
    let current = start;

    const timer = setInterval(() => {
      current += increment;
      if (current >= end) {
        element.textContent = end.toLocaleString();
        clearInterval(timer);
      } else {
        element.textContent = Math.floor(current).toLocaleString();
      }
    }, 16);
  }

  // Find stat values and animate them
  document.querySelectorAll('.stat-value').forEach(element => {
    const value = parseInt(element.textContent.replace(/[^0-9]/g, ''), 10);
    if (!isNaN(value) && value > 0) {
      const originalText = element.textContent;
      element.textContent = '0';
      
      setTimeout(() => {
        animateValue(element, 0, value, 800);
      }, 300);
    }
  });
}

// ========================================
// NOTIFICATIONS
// ========================================
function initializeNotifications() {
  document.querySelectorAll('.success, .error, .warning, .info').forEach(notification => {
    notification.style.opacity = '0';
    notification.style.transform = 'translateX(-100%)';
    notification.style.transition = 'all 0.4s cubic-bezier(0.4, 0, 0.2, 1)';

    setTimeout(() => {
      notification.style.opacity = '1';
      notification.style.transform = 'translateX(0)';
    }, 100);

    // Auto-close success notifications after 4 seconds
    if (notification.classList.contains('success')) {
      setTimeout(() => {
        notification.style.opacity = '0';
        notification.style.transform = 'translateX(-100%)';
        setTimeout(() => {
          notification.remove();
        }, 400);
      }, 4000);
    }
  });
}

// ========================================
// FILTER BUTTONS
// ========================================
function initializeFilterButtons() {
  document.querySelectorAll('.filter-btn').forEach(btn => {
    btn.style.transition = 'all 0.3s ease';

    btn.addEventListener('mouseenter', function() {
      this.style.transform = 'translateY(-2px)';
      this.style.boxShadow = '0 4px 12px rgba(93, 62, 31, 0.15)';
    });

    btn.addEventListener('mouseleave', function() {
      this.style.transform = 'translateY(0)';
      this.style.boxShadow = 'none';
    });
  });
}

// ========================================
// SELECT ENHANCEMENTS
// ========================================
function initializeSelectEnhancements() {
  document.querySelectorAll('select').forEach(select => {
    select.style.transition = 'all 0.3s ease';

    select.addEventListener('change', function() {
      // Add a subtle pulse effect
      this.style.transform = 'scale(0.98)';
      setTimeout(() => {
        this.style.transform = 'scale(1)';
      }, 100);
    });
  });
}

// ========================================
// UTILITY FUNCTIONS
// ========================================

/**
 * Show a toast notification
 */
function showToast(message, type = 'info', duration = 3000) {
  const toast = document.createElement('div');
  const colors = {
    success: '#10B981',
    error: '#EF4444',
    warning: '#F59E0B',
    info: '#3B82F6'
  };

  toast.style.cssText = `
    position: fixed;
    top: 20px;
    right: 20px;
    background: ${colors[type] || colors.info};
    color: white;
    padding: 1rem 1.5rem;
    border-radius: 8px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    z-index: 10000;
    animation: slideInRight 0.3s ease-out;
    font-weight: 600;
  `;

  toast.textContent = message;
  document.body.appendChild(toast);

  setTimeout(() => {
    toast.style.animation = 'slideOutRight 0.3s ease-in';
    setTimeout(() => toast.remove(), 300);
  }, duration);
}

/**
 * Debounce function for search inputs
 */
function debounce(func, wait) {
  let timeout;
  return function executedFunction(...args) {
    const later = () => {
      clearTimeout(timeout);
      func(...args);
    };
    clearTimeout(timeout);
    timeout = setTimeout(later, wait);
  };
}

/**
 * Smooth scroll to element
 */
function smoothScrollTo(element) {
  element.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

/**
 * Add ripple effect to buttons
 */
function addRippleEffect(button) {
  button.addEventListener('click', function(e) {
    const ripple = document.createElement('span');
    const rect = this.getBoundingClientRect();
    const size = Math.max(rect.width, rect.height);
    const x = e.clientX - rect.left - size / 2;
    const y = e.clientY - rect.top - size / 2;

    ripple.style.cssText = `
      position: absolute;
      width: ${size}px;
      height: ${size}px;
      background: rgba(255, 255, 255, 0.6);
      border-radius: 50%;
      left: ${x}px;
      top: ${y}px;
      pointer-events: none;
      animation: ripple 0.6s ease-out;
    `;

    this.style.position = 'relative';
    this.style.overflow = 'hidden';
    this.appendChild(ripple);

    setTimeout(() => ripple.remove(), 600);
  });
}

// ========================================
// RIPPLE ANIMATION CSS
// ========================================
if (!document.getElementById('ripple-css')) {
  const style = document.createElement('style');
  style.id = 'ripple-css';
  style.textContent = `
    @keyframes ripple {
      to {
        transform: scale(4);
        opacity: 0;
      }
    }
    
    @keyframes slideInRight {
      from {
        transform: translateX(400px);
        opacity: 0;
      }
      to {
        transform: translateX(0);
        opacity: 1;
      }
    }
    
    @keyframes slideOutRight {
      from {
        transform: translateX(0);
        opacity: 1;
      }
      to {
        transform: translateX(400px);
        opacity: 0;
      }
    }
  `;
  document.head.appendChild(style);
}

// Add ripple effects to all buttons
document.addEventListener('DOMContentLoaded', function() {
  setTimeout(() => {
    document.querySelectorAll('button, .btn, .btn-small, .filter-btn').forEach(btn => {
      if (btn.textContent.trim()) {
        addRippleEffect(btn);
      }
    });
  }, 500);
});

// ========================================
// AJAX POLLING FOR REAL-TIME UPDATES
// ========================================
/**
 * Start polling for order updates (kitchen/rider dashboards)
 * @param {string} role - 'kitchen' or 'rider'
 * @param {string} containerId - ID of container to update (e.g., 'kds-grid', 'rider-list')
 * @param {number} interval - Poll interval in milliseconds (default 5000)
 */
function startOrderPolling(role, containerId, interval = 5000) {
  if (!role || !['kitchen', 'rider'].includes(role)) {
    console.error('Invalid role for polling:', role);
    return;
  }

  const container = document.getElementById(containerId);
  if (!container) {
    console.warn('Container not found:', containerId);
    return;
  }

  let lastTimestamp = 0;

  function pollOrders() {
    fetch(`../api/poll_orders.php?role=${encodeURIComponent(role)}&since=${lastTimestamp}`)
      .then(resp => {
        if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
        return resp.json();
      })
      .then(data => {
        if (data.orders && Array.isArray(data.orders)) {
          lastTimestamp = data.timestamp || Math.floor(Date.now() / 1000);
          
          // Fire custom event so page can react (e.g., reload just the orders table)
          const event = new CustomEvent('ordersUpdated', {
            detail: { role, orders: data.orders }
          });
          document.dispatchEvent(event);
        }
      })
      .catch(err => {
        console.warn('Poll error:', err);
        // Continue polling despite errors
      });
  }

  // Start polling
  setInterval(pollOrders, interval);
  // Immediate first poll
  pollOrders();
}

// ========================================
// DEBUG UI OUTLINES (enabled via ?debug_ui=1)
// Adds temporary outlines to help visually diagnose layout issues
// without changing persistent styles.
document.addEventListener('DOMContentLoaded', function() {
  try {
    const params = new URLSearchParams(window.location.search);
    if (params.get('debug_ui') === '1') {
      const debugStyle = document.createElement('style');
      debugStyle.id = 'debug-ui-outline';
      debugStyle.textContent = `
        .container { outline: 2px dashed magenta !important; }
        .customer-nav { outline: 2px dashed cyan !important; }
        nav { outline: 1px dashed rgba(0,0,0,0.06) !important; }
      `;
      document.head.appendChild(debugStyle);
      console.log('UI debug outlines enabled');
    }
  } catch (e) {
    console.warn('Failed to apply debug UI outlines', e);
  }
});
