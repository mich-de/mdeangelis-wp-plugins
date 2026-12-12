(function (blocks, element, blockEditor, components) {
  var el = element.createElement;
  var useBlockProps = blockEditor.useBlockProps;
  var Dashicon = components.Dashicon;

  var defs = window.mhsHomeBlocksData || {};

  Object.keys(defs).forEach(function (key) {
    var def = defs[key];
    var supportsText = true;

    blocks.registerBlockType('mhs-home/' + key, {
      title: def.title,
      description: def.desc,
      icon: def.icon || 'layout',
      category: 'mhs-home',
      supports: {
        html: false,
        reusable: false
      },
      attributes: {
        kicker: { type: 'string', default: '' },
        title: { type: 'string', default: '' },
        lead: { type: 'string', default: '' },
        hidden: { type: 'boolean', default: false }
      },
      edit: function (props) {
        var attrs = props.attributes;
        var isHidden = !!attrs.hidden;

        var blockProps = useBlockProps({
          className: 'mhs-hb-card' + (isHidden ? ' is-hidden' : '')
        });

        var kickerVal = attrs.kicker !== '' ? attrs.kicker : (def.defaultKicker || '');
        var titleVal = attrs.title !== '' ? attrs.title : (def.defaultTitle || '');
        var leadVal = attrs.lead !== '' ? attrs.lead : (def.defaultLead || '');
        var hasCustom = attrs.kicker !== '' || attrs.title !== '' || attrs.lead !== '';

        return el(
          'div',
          blockProps,
          el(
            'div',
            { className: 'mhs-hb-card__head' },
            el(
              'div',
              { className: 'mhs-hb-card__icon' },
              el(Dashicon, { icon: isHidden ? 'hidden' : (def.icon || 'layout') })
            ),
            el(
              'div',
              { className: 'mhs-hb-card__meta' },
              el('strong', { className: 'mhs-hb-card__title' }, def.title),
              el(
                'span',
                { className: 'mhs-hb-card__desc' },
                isHidden ? 'Nascosta sul sito — clicca "Mostra sul sito" per riattivarla.' : def.desc
              )
            ),
            hasCustom &&
              el(
                'button',
                {
                  type: 'button',
                  className: 'mhs-hb-btn mhs-hb-btn--ghost',
                  onClick: function () {
                    props.setAttributes({ kicker: '', title: '', lead: '' });
                  }
                },
                'Ripristina testi'
              ),
            el(
              'button',
              {
                type: 'button',
                className: 'mhs-hb-btn ' + (isHidden ? 'mhs-hb-btn--primary' : ''),
                onClick: function () {
                  props.setAttributes({ hidden: !isHidden });
                }
              },
              isHidden ? 'Mostra sul sito' : 'Nascondi'
            ),
            el(
              'span',
              { className: 'mhs-hb-card__badge' + (isHidden ? ' is-off' : '') },
              isHidden ? 'Nascosta' : 'Visibile'
            )
          ),
          supportsText &&
            !isHidden &&
            el(
              'div',
              { className: 'mhs-hb-card__fields' },
              key !== 'cta' &&
                key !== 'search' &&
                el(
                  'label',
                  { className: 'mhs-hb-field' },
                  el('span', null, key === 'hero' ? 'Occhiello' : 'Sopratitolo'),
                  el('input', {
                    type: 'text',
                    value: kickerVal,
                    onChange: function (e) {
                      props.setAttributes({ kicker: e.target.value });
                    }
                  })
                ),
              el(
                'label',
                { className: 'mhs-hb-field' },
                el('span', null, 'Titolo sezione'),
                el('input', {
                  type: 'text',
                  value: titleVal,
                  onChange: function (e) {
                    props.setAttributes({ title: e.target.value });
                  }
                })
              ),
              def.hasLead &&
                el(
                  'label',
                  { className: 'mhs-hb-field mhs-hb-field--full' },
                  el('span', null, 'Sottotitolo / Descrizione'),
                  el('textarea', {
                    rows: 3,
                    value: leadVal,
                    onChange: function (e) {
                      props.setAttributes({ lead: e.target.value });
                    }
                  })
                )
            )
        );
      },
      save: function () {
        return null;
      }
    });
  });
})(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components);