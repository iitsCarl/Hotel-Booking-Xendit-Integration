import {
  ClassicEditor,
  AccessibilityHelp,
  Alignment,
  Autoformat,
  AutoImage,
  AutoLink,
  Autosave,
  BalloonToolbar,
  BlockQuote,
  Bold,
  Code,
  CodeBlock,
  Essentials,
  FindAndReplace,
  FontBackgroundColor,
  FontColor,
  FontFamily,
  FontSize,
  FullPage,
  GeneralHtmlSupport,
  Heading,
  Highlight,
  HorizontalLine,
  HtmlComment,
  HtmlEmbed,
  ImageBlock,
  ImageCaption,
  ImageInline,
  ImageInsert,
  ImageInsertViaUrl,
  ImageResize,
  ImageStyle,
  ImageTextAlternative,
  ImageToolbar,
  ImageUpload,
  Indent,
  IndentBlock,
  Italic,
  Link,
  LinkImage,
  List,
  ListProperties,
  MediaEmbed,
  Paragraph,
  PasteFromOffice,
  RemoveFormat,
  SelectAll,
  ShowBlocks,
  SourceEditing,
  SpecialCharacters,
  SpecialCharactersArrows,
  SpecialCharactersCurrency,
  SpecialCharactersEssentials,
  SpecialCharactersLatin,
  SpecialCharactersMathematical,
  SpecialCharactersText,
  Strikethrough,
  Style,
  Subscript,
  Superscript,
  Table,
  TableCaption,
  TableCellProperties,
  TableColumnResize,
  TableProperties,
  TableToolbar,
  TextPartLanguage,
  TextTransformation,
  TodoList,
  Underline,
  Undo
} from 'ckeditor5';

import translations from 'ckeditor5/translations/fr.js';

import fontAwesomeInsert from './fontAwesomeInsert.js';

const editorConfig = {
  toolbar: {
    items: [
      'undo', 'redo','|',
      'heading', 'style','|',
      'bold', 'italic', 'strikethrough', 'underline', 'code', 'subscript', 'superscript', 'removeFormat', '|','alignment', '|',
      'fontSize', 'fontColor', '|',
      'bulletedList', 'numberedList', 'outdent', 'indent',
      '|',
      'link', 'horizontalLine', 'insertTable', 'blockQuote', 'specialCharacters', '|',
      'imageInsert', 'mediaEmbed', '|',
      'showBlocks', 'sourceEditing', '|',
      'fontAwesome'
    ],
	shouldNotGroupWhenFull: true
  },
  plugins: [
    AccessibilityHelp,
    Alignment,
    Autoformat,
    AutoImage,
    AutoLink,
    Autosave,
    BalloonToolbar,
    BlockQuote,
    Bold,
    Code,
    CodeBlock,
    Essentials,
    FindAndReplace,
    FontBackgroundColor,
    FontColor,
    FontFamily,
    FontSize,
    FullPage,
    GeneralHtmlSupport,
    Heading,
    Highlight,
    HorizontalLine,
    HtmlComment,
    HtmlEmbed,
    ImageBlock,
    ImageCaption,
    ImageInline,
    ImageInsert,
    ImageInsertViaUrl,
    ImageResize,
    ImageStyle,
    ImageTextAlternative,
    ImageToolbar,
    ImageUpload,
    Indent,
    IndentBlock,
    Italic,
    Link,
    LinkImage,
    List,
    ListProperties,
    MediaEmbed,
    Paragraph,
    PasteFromOffice,
    RemoveFormat,
    SelectAll,
    ShowBlocks,
    SourceEditing,
    SpecialCharacters,
    SpecialCharactersArrows,
    SpecialCharactersCurrency,
    SpecialCharactersEssentials,
    SpecialCharactersLatin,
    SpecialCharactersMathematical,
    SpecialCharactersText,
    Strikethrough,
    Style,
    Subscript,
    Superscript,
    Table,
    TableCaption,
    TableCellProperties,
    TableColumnResize,
    TableProperties,
    TableToolbar,
    TextPartLanguage,
    TextTransformation,
    TodoList,
    Underline,
    Undo,
    fontAwesomeInsert
  ],
  balloonToolbar: ['bold', 'italic', '|', 'link', 'insertImage', '|', 'bulletedList', 'numberedList'],
  fontFamily: { supportAllValues: true },
  fontSize: { options: [10, 12, 14, 'default', 18, 20, 22], supportAllValues: true },
  heading: {
    options: [
      { model: 'paragraph', title: 'Paragraphe', class: 'ck-heading_paragraph' },
      { model: 'heading1', view: 'h1', title: 'Titre 1', class: 'ck-heading_heading1' },
      { model: 'heading2', view: 'h2', title: 'Titre 2', class: 'ck-heading_heading2' },
      { model: 'heading3', view: 'h3', title: 'Titre 3', class: 'ck-heading_heading3' },
      { model: 'heading4', view: 'h4', title: 'Titre 4', class: 'ck-heading_heading4' }
    ]
  },
  htmlSupport: {
    allow: [
      { name: /^.*$/, styles: true, attributes: true, classes: true }
    ],
    allowEmpty: [ 'i', 'span' ]
  },
  link: {
    defaultProtocol: 'https://',
    decorators: {
      openInNewTab: {
        mode: 'manual',
        label: 'Ouvrir dans un nouvel onglet',
        attributes: { target: '_blank' }
      },
      isLinkButton: {
        mode: 'manual',
        label: 'Mon lien est un bouton',
        attributes: { class: 'btn btn-primary' }
      }
    }
  },
  image: {
    toolbar: [
      'toggleImageCaption','imageTextAlternative','|',
      'imageStyle:inline','imageStyle:wrapText','imageStyle:breakText','|',
      'resizeImage'
    ]
  },
  language: 'fr',
  list: { properties: { styles: true, startIndex: true, reversed: true } },
  placeholder: '...',
  style: {
    definitions: [
      { name: 'Paragraphe focus', element: 'p', classes: ['lead'] },
      { name: 'Multilignes focus', element: 'div', classes: ['hotBox'] }
    ]
  },
  table: {
    contentToolbar: ['tableColumn', 'tableRow', 'mergeTableCells', 'tableProperties', 'tableCellProperties']
  },
  translations: [translations],
  contentsCss : '/templates/default/assets/fontawesome/css/light.min.css',
  allowedContent : true
};

// Initialisation sur tes textareas (identique à ta base)
$(function(){
  'use strict';
  window.DevCarlEditors = window.DevCarlEditors instanceof Map ? window.DevCarlEditors : new Map();
  if($('textarea[data-editor="1"]').length){
    $('textarea[data-editor="1"]').each(function(index, elm){

      ClassicEditor.create(document.querySelector('#'+elm.id), editorConfig)
      .then(editor => {
        window.DevCarlEditors.set(elm.id, editor);

        if (window.DevCarlMediaLibrary) {
          const button = document.createElement('button');
          button.type = 'button';
          button.className = 'ck ck-button';
          button.textContent = window.DevCarlAdmin.messages.mediaLibraryTitle;
          button.title = window.DevCarlAdmin.messages.mediaLibraryTitle;
          button.addEventListener('click', () => {
            window.DevCarlMediaLibrary.open({ type: 'all' }).then(media => {
              if (media && media.url) {
                if (media.type === 'image') {
                  editor.execute('insertImage', { source: media.optimized_url || media.url });
                } else {
                  editor.model.change(writer => {
                    const label = media.label || media.filename || media.url;
                    editor.model.insertContent(writer.createText(label, { linkHref: media.url }));
                  });
                }
                editor.editing.view.focus();
              }
            });
          });
          const toolbar = editor.ui.view.toolbar.element.querySelector('.ck-toolbar__items');
          if (toolbar) toolbar.appendChild(button);
        }

        // Uploader custom
        editor.plugins.get('FileRepository').createUploadAdapter = loader => {
          return {
            upload: async () => {
              const file = await loader.file;
              const data = new FormData();
              data.append('upload', file);
              data.append('csrf_token', window.DevCarlAdmin.csrfToken);
              data.append('module', window.DevCarlAdmin.module);

              const response = await fetch(window.DevCarlAdmin.baseUrl + '/xhr/uploader', {
                method: 'POST',
                body: data,
                headers: {
                  'X-CSRF-Token': window.DevCarlAdmin.csrfToken,
                  'X-Requested-With': 'XMLHttpRequest'
                }
              });

              const result = await response.json();
              if (result.url) return { default: result.url };
              return Promise.reject(result.error.message);
            }
          };
        };

        // Ajout class img-fluid
        editor.model.document.on('change:data', () => {
          editor.editing.view.change(writer => {
            const images = Array.from(editor.editing.view.document.getRoot().getChildren())
              .flatMap(el => Array.from(el.getChildren()))
              .filter(child => child.is('element', 'img'));

            images.forEach(img => { if (!img.hasClass('img-fluid')) writer.addClass('img-fluid', img); });
          });
        });

        // Cleanup des images supprimées
        let previousImages = new Set(
          Array.from(new DOMParser().parseFromString(editor.getData(), 'text/html')
          .querySelectorAll('img'))
          .map(img => img.getAttribute('src'))
          .filter(src => src !== null)
        );

        editor.model.document.on('change:data', () => {
          elm.value = editor.getData();
          elm.dispatchEvent(new Event('input', { bubbles: true }));
          const currentImages = new Set(
            Array.from(new DOMParser().parseFromString(editor.getData(), 'text/html')
            .querySelectorAll('img'))
            .map(img => img.getAttribute('src'))
            .filter(src => src !== null)
          );

          const deletedImages = [...previousImages].filter(src => !currentImages.has(src));

          deletedImages.forEach(src => {
            fetch(window.DevCarlAdmin.baseUrl + '/xhr/remover', {
              method: 'POST',
              headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': window.DevCarlAdmin.csrfToken
              },
              body: JSON.stringify({ filePath: src, module: window.DevCarlAdmin.module })
            })
            .then(r => r.json())
            .then(result => {
              if(result.status !== 'success') console.error('File deletion failed: ', result.error.message);
            })
            .catch(err => console.error('File deletion error: ', err));
          });

          previousImages = currentImages;
        });
      })
      .catch(error => console.error(error));
    });
  }
});
