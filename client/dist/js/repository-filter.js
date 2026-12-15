/**
 * Visitor filter for the GitHub repository list element.
 *
 * Each list is wrapped in [data-github-repository-list]; the filter form is
 * [data-github-repository-filter] and every tile carries the data attributes
 * of GitHubRepository::getFilterAttributes(). Without JavaScript the form
 * stays hidden and all tiles remain visible.
 */
(function () {
  'use strict';

  /**
   * Whether a tile matches the current form values.
   *
   * @param {HTMLElement} tile
   * @param {{search: string, language: string, translation: string, account: string}} values
   * @returns {boolean}
   */
  function matches(tile, values) {
    var data = tile.dataset;

    if (values.search) {
      var haystack = data.search || '';
      var terms = values.search.split(/\s+/);
      for (var i = 0; i < terms.length; i++) {
        if (terms[i] && haystack.indexOf(terms[i]) === -1) {
          return false;
        }
      }
    }

    if (values.language && data.language !== values.language) {
      return false;
    }

    if (values.translation && (data.translations || '').split(' ').indexOf(values.translation) === -1) {
      return false;
    }

    if (values.account && data.account !== values.account) {
      return false;
    }

    return true;
  }

  /**
   * Reads a form control value, or an empty string if the control is not rendered.
   *
   * @param {HTMLFormElement} form
   * @param {string} name
   * @returns {string}
   */
  function valueOf(form, name) {
    var control = form.elements.namedItem(name);
    return control ? String(control.value || '').trim() : '';
  }

  /**
   * Wires up one filter form.
   *
   * @param {HTMLFormElement} form
   */
  function init(form) {
    var list = form.closest('[data-github-repository-list]');
    if (!list) {
      return;
    }

    var tiles = list.querySelectorAll('[data-github-repository]');
    var empty = form.querySelector('[data-github-repository-filter-empty]');

    function apply() {
      var values = {
        search: valueOf(form, 'search').toLowerCase(),
        language: valueOf(form, 'language'),
        translation: valueOf(form, 'translation'),
        account: valueOf(form, 'account')
      };
      var visible = 0;

      for (var i = 0; i < tiles.length; i++) {
        var show = matches(tiles[i], values);
        tiles[i].style.display = show ? '' : 'none';
        if (show) {
          visible++;
        }
      }

      if (empty) {
        empty.hidden = visible > 0;
      }
    }

    form.addEventListener('submit', function (event) {
      event.preventDefault();
    });
    form.addEventListener('input', apply);
    form.addEventListener('change', apply);
    form.hidden = false;
    apply();
  }

  function initAll() {
    var forms = document.querySelectorAll('[data-github-repository-filter]');
    for (var i = 0; i < forms.length; i++) {
      init(forms[i]);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAll);
  } else {
    initAll();
  }
})();
