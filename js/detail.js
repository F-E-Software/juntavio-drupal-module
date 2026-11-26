/**
 * @file
 * Juntavio Events detail page helpers.
 *
 * - [data-jv-map]: replaces the click-to-load placeholder with the map
 *   embed stored in its <template> when "Show map" is pressed.
 * - [data-jv-copy]: copies the event link to the clipboard.
 * - [data-jv-share]: opens the device's share sheet (Web Share API).
 *
 * Buttons that need an API the browser lacks stay hidden.
 */
((Drupal, once) => {
  function loadMap(container) {
    const template = container.querySelector('template');
    if (!template) {
      return;
    }
    const embed = document.importNode(template.content, true);
    container.replaceChildren(embed);
    container.removeAttribute('data-jv-map');
    container.classList.add('is-loaded');
    window.dispatchEvent(
      new window.CustomEvent('juntavio-events:map-loaded', {
        detail: { container },
      }),
    );
    Drupal.attachBehaviors(container);
  }

  Drupal.behaviors.juntavioEventsDetail = {
    attach(context) {
      once('jv-map', '[data-jv-map]', context).forEach((container) => {
        const button = container.querySelector('[data-jv-map-load]');
        if (button) {
          button.addEventListener('click', () => loadMap(container));
        }
      });

      if (window.navigator.clipboard) {
        once('jv-copy', '[data-jv-copy]', context).forEach((button) => {
          button.hidden = false;
          button.addEventListener('click', () => {
            window.navigator.clipboard
              .writeText(button.getAttribute('data-jv-copy'))
              .then(() => {
                const label = button.textContent;
                button.textContent = button.getAttribute('data-done') || label;
                window.setTimeout(() => {
                  button.textContent = label;
                }, 2000);
              });
          });
        });
      }

      if (window.navigator.share) {
        once('jv-share', '[data-jv-share]', context).forEach((button) => {
          button.hidden = false;
          button.addEventListener('click', () => {
            window.navigator
              .share({
                title: button.getAttribute('data-title'),
                url: button.getAttribute('data-url'),
              })
              .catch(() => {});
          });
        });
      }
    },
  };
})(Drupal, once);
