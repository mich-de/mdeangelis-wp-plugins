/* Rental editor: photo picker with drag reorder, repeatable rows, rates and
   availability tables. No dependencies beyond media-views. */
(function () {
  'use strict';

  var box = document.getElementById('mhs-rental-form');
  if (!box) return;

  var strings = window.mhsRentalsL10n || {
    makeCover: 'Make cover',
    cover: 'Cover',
    removePhoto: 'Remove photo',
    photos: 'Photos',
    usePhotos: 'Use photos'
  };

  /* ---------- photos ---------- */
  var photoList = box.querySelector('#mhs-photo-list');
  var addPhotos = box.querySelector('#mhs-add-photos');
  var emptyPhotos = box.querySelector('#mhs-photo-empty');

  function refreshPhotos() {
    if (!photoList) return;
    var items = photoList.querySelectorAll('.mhs-photo');
    Array.prototype.forEach.call(items, function (item, i) {
      item.classList.toggle('is-cover', i === 0);
      var badge = item.querySelector('.mhs-cover-badge');
      if (badge) badge.hidden = i !== 0;
      var makeCover = item.querySelector('.mhs-make-cover');
      if (makeCover) makeCover.hidden = i === 0;
    });
    if (emptyPhotos) emptyPhotos.hidden = items.length > 0;
    var count = box.querySelector('#mhs-photo-count');
    if (count) count.textContent = String(items.length);
  }

  function photoFigure(id, index, url) {
    var fig = document.createElement('figure');
    fig.className = 'mhs-photo';
    fig.draggable = true;
    fig.setAttribute('data-id', String(id));

    var input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'mhs[photos][]';
    input.value = String(id) + ':' + String(index);

    var img = document.createElement('img');
    if (typeof url === 'string' && /^(https?:|\/)/i.test(url)) {
      img.src = url;
    }
    img.alt = '';

    var makeCover = document.createElement('button');
    makeCover.type = 'button';
    makeCover.className = 'mhs-make-cover';
    makeCover.hidden = true;
    makeCover.textContent = String(strings.makeCover || '');

    var removeBtn = document.createElement('button');
    removeBtn.type = 'button';
    removeBtn.className = 'mhs-remove';
    removeBtn.setAttribute('aria-label', String(strings.removePhoto || ''));
    removeBtn.textContent = '\u00d7';

    var badge = document.createElement('span');
    badge.className = 'mhs-cover-badge';
    badge.textContent = String(strings.cover || '');

    fig.appendChild(input);
    fig.appendChild(img);
    fig.appendChild(makeCover);
    fig.appendChild(removeBtn);
    fig.appendChild(badge);
    return fig;
  }

  if (photoList && addPhotos && window.wp && window.wp.media) {
    addPhotos.addEventListener('click', function (e) {
      e.preventDefault();
      var onlyThis = document.getElementById('mhs-photos-all');
      var library = { type: 'image' };
      var group = addPhotos.getAttribute('data-group');
      if (group && !(onlyThis && onlyThis.checked)) {
        // Core turns the taxonomy slug into a filter on the media query.
        library.media_rental = group;
      }
      var frame = window.wp.media({
        title: addPhotos.getAttribute('data-title') || strings.photos,
        button: { text: addPhotos.getAttribute('data-button') || strings.usePhotos },
        library: library,
        multiple: 'add'
      });
      frame.on('select', function () {
        var selection = frame.state().get('selection');
        selection.each(function (attachment) {
          var a = attachment.toJSON();
          var url = (a.sizes && (a.sizes.thumbnail || a.sizes.medium || a.sizes.full)) || a;
          var id = String(a.id);
          var exists = Array.prototype.some.call(photoList.querySelectorAll('.mhs-photo'), function (el) {
            return el.getAttribute('data-id') === id;
          });
          if (exists) return;
          // -1: the save handler assigns the next free source index.
          photoList.appendChild(photoFigure(id, '-1', url.url));
        });
        refreshPhotos();
      });
      frame.open();
    });

    photoList.addEventListener('click', function (e) {
      var cover = e.target.closest('.mhs-make-cover');
      if (cover) {
        e.preventDefault();
        var tile = cover.closest('.mhs-photo');
        if (tile && photoList.firstElementChild !== tile) {
          photoList.insertBefore(tile, photoList.firstElementChild);
          refreshPhotos();
        }
        return;
      }

      var remove = e.target.closest('.mhs-remove');
      if (!remove) return;
      e.preventDefault();
      var figure = remove.closest('.mhs-photo');
      if (figure) figure.parentNode.removeChild(figure);
      refreshPhotos();
    });

    var dragged = null;
    photoList.addEventListener('dragstart', function (e) {
      var figure = e.target.closest('.mhs-photo');
      if (!figure) return;
      dragged = figure;
      figure.classList.add('is-dragging');
      e.dataTransfer.effectAllowed = 'move';
      // Firefox needs data for the drag to start.
      try { e.dataTransfer.setData('text/plain', figure.getAttribute('data-id')); } catch (err) {}
    });
    photoList.addEventListener('dragend', function () {
      if (dragged) dragged.classList.remove('is-dragging');
      dragged = null;
      refreshPhotos();
    });
    photoList.addEventListener('dragover', function (e) {
      if (!dragged) return;
      e.preventDefault();
      var target = e.target.closest('.mhs-photo');
      if (!target || target === dragged) return;
      var rect = target.getBoundingClientRect();
      var after = (e.clientX - rect.left) > rect.width / 2;
      photoList.insertBefore(dragged, after ? target.nextSibling : target);
    });
    photoList.addEventListener('drop', function (e) {
      if (!dragged) return;
      e.preventDefault();
    });
  }

  refreshPhotos();

  /* ---------- repeatable text rows ---------- */
  function addRow(container) {
    var row = container.querySelector('.mhs-row');
    if (!row) return;
    var copy = row.cloneNode(true);
    Array.prototype.forEach.call(copy.querySelectorAll('input, textarea'), function (input) {
      if (input.type === 'checkbox' || input.type === 'radio') input.checked = false;
      else input.value = '';
    });
    container.appendChild(copy);
    var first = copy.querySelector('input, textarea');
    if (first) first.focus();
  }

  box.addEventListener('click', function (e) {
    var add = e.target.closest('[data-mhs-add]');
    if (add) {
      e.preventDefault();
      var target = box.querySelector(add.getAttribute('data-mhs-add'));
      if (target) addRow(target);
      return;
    }
    var del = e.target.closest('.mhs-row-del');
    if (del) {
      e.preventDefault();
      var row = del.closest('.mhs-row');
      var parent = row && row.parentNode;
      if (row && parent && parent.querySelectorAll('.mhs-row').length > 1) row.parentNode.removeChild(row);
      else if (row) {
        Array.prototype.forEach.call(row.querySelectorAll('input, textarea'), function (input) {
          if (input.type === 'checkbox' || input.type === 'radio') input.checked = false;
          else input.value = '';
        });
      }
    }
  });

  /* ---------- table rows (rates, availability) ---------- */
  box.addEventListener('click', function (e) {
    var add = e.target.closest('[data-mhs-table-add]');
    if (add) {
      e.preventDefault();
      var body = box.querySelector(add.getAttribute('data-mhs-table-add'));
      if (!body) return;
      var template = body.querySelector('tr[data-row]');
      if (!template) return;
      var copy = template.cloneNode(true);
      Array.prototype.forEach.call(copy.querySelectorAll('input, select'), function (input) {
        if (input.type === 'checkbox') input.checked = false;
        else if (input.tagName === 'SELECT') input.selectedIndex = 0;
        else input.value = '';
      });
      body.appendChild(copy);
      var first = copy.querySelector('input');
      if (first) first.focus();
      return;
    }
    var remove = e.target.closest('[data-mhs-table-del]');
    if (remove) {
      e.preventDefault();
      var tr = remove.closest('tr');
      if (tr) tr.parentNode.removeChild(tr);
    }
  });
  /* ---------- nearby places ---------- */
  var placeList = box.querySelector('#mhs-places-rows');

  function refreshPlaces() {
    if (!placeList) return;
    var count = 0;
    Array.prototype.forEach.call(placeList.querySelectorAll('.mhs-place'), function (row) {
      if (!row.hasAttribute('data-template')) count++;
    });
    var badge = box.querySelector('[data-mhs-place-count]');
    if (badge) badge.textContent = String(count);
  }

  if (placeList) {
    box.addEventListener('click', function (e) {
      var add = e.target.closest('[data-mhs-place-add]');
      if (add) {
        e.preventDefault();
        var template = placeList.querySelector('.mhs-place[data-template]');
        if (!template) return;
        var copy = template.cloneNode(true);
        copy.removeAttribute('data-template');
        copy.removeAttribute('hidden');
        placeList.appendChild(copy);
        refreshPlaces();
        var first = copy.querySelector('input, select');
        if (first) first.focus();
        return;
      }

      var remove = e.target.closest('[data-mhs-place-del]');
      if (remove) {
        e.preventDefault();
        var row = remove.closest('.mhs-place');
        if (row) row.parentNode.removeChild(row);
        refreshPlaces();
      }
    });
  }

  /* ---------- amenity counters ---------- */
  var amenityBlocks = box.querySelectorAll('[data-mhs-amenity]');

  // Same rule as the save routine: trim, drop blanks and keep unique lines.
  function amenityCount(textarea) {
    var seen = {};
    var n = 0;
    textarea.value.split(/\r\n|\r|\n/).forEach(function (line) {
      var item = line.trim();
      if (item !== '' && !seen[item]) {
        seen[item] = true;
        n++;
      }
    });
    return n;
  }

  function refreshAmenities() {
    var total = 0;
    Array.prototype.forEach.call(amenityBlocks, function (block) {
      Array.prototype.forEach.call(block.querySelectorAll('textarea[data-lang]'), function (ta) {
        var n = amenityCount(ta);
        total += n;
        var badge = block.querySelector('b[data-mhs-count="' + ta.getAttribute('data-lang') + '"]');
        if (badge) badge.textContent = String(n);
      });
    });
    var all = box.querySelector('[data-mhs-amenity-total]');
    if (all) all.textContent = String(total);
  }

  Array.prototype.forEach.call(amenityBlocks, function (block) {
    Array.prototype.forEach.call(block.querySelectorAll('textarea[data-lang]'), function (ta) {
      ta.addEventListener('input', refreshAmenities);
    });
  });

  var amenitiesWrap = box.querySelector('#mhs-amenities');
  if (amenitiesWrap) {
    amenitiesWrap.addEventListener('click', function (e) {
      var openBtn = e.target.closest('[data-mhs-amenities-open]');
      var closeBtn = e.target.closest('[data-mhs-amenities-close]');
      if (!openBtn && !closeBtn) return;
      e.preventDefault();
      var shouldOpen = !!openBtn;
      Array.prototype.forEach.call(amenitiesWrap.querySelectorAll('[data-mhs-amenity]'), function (el) {
        el.open = shouldOpen;
      });
    });
  }

  /* ---------- Google Maps URL -> lat/lng + global places picker ---------- */
  function parseMapsUrl(url) {
    if (!url) return null;
    var patterns = [
      /!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/,
      /@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/,
      /[?&](?:q|ll|query|center)=(-?\d+(?:\.\d+)?)(?:,|%2C)\s*(-?\d+(?:\.\d+)?)/i,
      /\/search\/(-?\d+(?:\.\d+)?),\+?(-?\d+(?:\.\d+)?)/
    ];
    for (var i = 0; i < patterns.length; i++) {
      var m = url.match(patterns[i]);
      if (m) {
        var lat = parseFloat(m[1]);
        var lng = parseFloat(m[2]);
        if (!isNaN(lat) && !isNaN(lng) && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180 && (lat !== 0 || lng !== 0)) {
          return { lat: lat.toFixed(6), lng: lng.toFixed(6) };
        }
      }
    }
    return null;
  }

  var rentalMapsInput = box.querySelector('input[name="mhs[maps_url]"]');
  if (rentalMapsInput) {
    rentalMapsInput.addEventListener('input', function () {
      var coords = parseMapsUrl(rentalMapsInput.value.trim());
      if (!coords) return;
      var latInput = box.querySelector('input[name="mhs[lat]"]');
      var lngInput = box.querySelector('input[name="mhs[lng]"]');
      if (latInput) latInput.value = coords.lat;
      if (lngInput) lngInput.value = coords.lng;
    });
  }

  var gpPicker = box.querySelector('.mhs-gp-picker');
  if (gpPicker) {
    function refreshGpCounts() {
      var totalChecked = gpPicker.querySelectorAll('input[type="checkbox"]:checked').length;
      var summary = gpPicker.querySelector('[data-mhs-gp-summary]');
      if (summary) summary.textContent = totalChecked + ' selezionati';

      Array.prototype.forEach.call(gpPicker.querySelectorAll('[data-mhs-gp-zone]'), function (zoneEl) {
        var total = zoneEl.querySelectorAll('input[type="checkbox"]').length;
        var checked = zoneEl.querySelectorAll('input[type="checkbox"]:checked').length;
        var badge = zoneEl.querySelector('[data-mhs-gp-zone-count]');
        if (badge) badge.textContent = checked + ' / ' + total;
      });
    }

    gpPicker.addEventListener('change', refreshGpCounts);

    gpPicker.addEventListener('click', function (e) {
      var zoneAll = e.target.closest('[data-mhs-gp-zone-all]');
      var zoneNone = e.target.closest('[data-mhs-gp-zone-none]');
      if (zoneAll || zoneNone) {
        e.preventDefault();
        e.stopPropagation();
        var zoneEl = e.target.closest('[data-mhs-gp-zone]');
        if (zoneEl) {
          Array.prototype.forEach.call(zoneEl.querySelectorAll('input[type="checkbox"]'), function (cb) {
            cb.checked = !!zoneAll;
          });
          refreshGpCounts();
        }
        return;
      }

      var allBtn = e.target.closest('[data-mhs-gp-all]');
      var noneBtn = e.target.closest('[data-mhs-gp-none]');
      if (!allBtn && !noneBtn) return;
      e.preventDefault();
      var checked = !!allBtn;
      Array.prototype.forEach.call(gpPicker.querySelectorAll('input[type="checkbox"]'), function (cb) {
        cb.checked = checked;
      });
      refreshGpCounts();
    });

    var searchInput = gpPicker.querySelector('[data-mhs-gp-search]');
    if (searchInput) {
      searchInput.addEventListener('input', function () {
        var q = searchInput.value.trim().toLowerCase();
        Array.prototype.forEach.call(gpPicker.querySelectorAll('[data-mhs-gp-zone]'), function (zoneEl) {
          var anyVisible = false;
          Array.prototype.forEach.call(zoneEl.querySelectorAll('[data-mhs-gp-item]'), function (item) {
            var name = item.getAttribute('data-name') || '';
            var match = q === '' || name.indexOf(q) !== -1;
            item.hidden = !match;
            if (match) anyVisible = true;
          });
          zoneEl.hidden = !anyVisible;
          if (q !== '' && anyVisible) zoneEl.open = true;
        });
      });
    }
  }
})();

(function () {
  var page = document.getElementById('mhs-global-places-page');
  if (!page) return;

  function parseMapsUrl(url) {
    if (!url) return null;
    var patterns = [
      /!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/,
      /@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/,
      /[?&](?:q|ll|query|center)=(-?\d+(?:\.\d+)?)(?:,|%2C)\s*(-?\d+(?:\.\d+)?)/i,
      /\/search\/(-?\d+(?:\.\d+)?),\+?(-?\d+(?:\.\d+)?)/
    ];
    for (var i = 0; i < patterns.length; i++) {
      var m = url.match(patterns[i]);
      if (m) {
        var lat = parseFloat(m[1]);
        var lng = parseFloat(m[2]);
        if (!isNaN(lat) && !isNaN(lng) && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180 && (lat !== 0 || lng !== 0)) {
          return { lat: lat.toFixed(6), lng: lng.toFixed(6) };
        }
      }
    }
    return null;
  }

  var rows = document.getElementById('mhs-gp-rows');
  if (!rows) return;

  page.addEventListener('click', function (e) {
    var addBtn = e.target.closest('[data-mhs-gp-add]');
    if (addBtn) {
      e.preventDefault();
      var tpl = rows.querySelector('[data-template]');
      if (!tpl) return;
      var copy = tpl.cloneNode(true);
      copy.removeAttribute('data-template');
      copy.removeAttribute('hidden');

      var zoneSlug = addBtn.getAttribute('data-zone') || '';
      var zoneSelect = copy.querySelector('select[name="mhs_gp[zone][]"]');
      if (zoneSelect) {
        zoneSelect.value = zoneSlug;
      }

      var targetList = null;
      Array.prototype.some.call(rows.querySelectorAll('[data-zone-list]'), function (el) {
        if (el.getAttribute('data-zone-list') === zoneSlug) {
          targetList = el;
          return true;
        }
        return false;
      });
      if (targetList) {
        var zoneDetails = targetList.closest('details');
        if (zoneDetails) zoneDetails.open = true;
        var btnWrap = targetList.querySelector('p:last-child');
        if (btnWrap) {
          targetList.insertBefore(copy, btnWrap);
        } else {
          targetList.appendChild(copy);
        }
      } else {
        rows.appendChild(copy);
      }

      var first = copy.querySelector('input[type="text"]');
      if (first) first.focus();
      return;
    }

    var delBtn = e.target.closest('[data-mhs-gp-del]');
    if (delBtn) {
      e.preventDefault();
      var row = delBtn.closest('[data-row]');
      if (row) row.parentNode.removeChild(row);
    }
  });

  rows.addEventListener('input', function (e) {
    var mapsInput = e.target.closest('[data-mhs-maps-input]');
    if (!mapsInput) return;
    var row = mapsInput.closest('[data-row]');
    if (!row) return;
    var coords = parseMapsUrl(mapsInput.value.trim());
    if (!coords) return;
    var latEl = row.querySelector('[data-mhs-lat]');
    var lngEl = row.querySelector('[data-mhs-lng]');
    if (latEl) latEl.value = coords.lat;
    if (lngEl) lngEl.value = coords.lng;
  });
})();