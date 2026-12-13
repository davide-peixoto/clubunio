(function (wp) {
    "use strict";

    const german = document.documentElement.lang.toLowerCase().startsWith("de");
    const labels = german
        ? { url: "Einbettungs-URL", height: "Höhe in Pixeln", preview: "ClubUnio-Vorschau", empty: "Gib eine ClubUnio-Einbettungs-URL ein." }
        : { url: "Embed URL", height: "Height in pixels", preview: "ClubUnio preview", empty: "Enter a ClubUnio embed URL." };
    const element = wp.element.createElement;
    const urlPattern = /^https:\/\/dev\.clubunio\.ch\/api\/v1\/website-embeds\/[a-f0-9]{32}(?:\/(?:de|en))?$/;

    wp.blocks.registerBlockType("clubunio/embed", {
        title: "ClubUnio",
        category: "widgets",
        attributes: {
            url: { type: "string", default: "" },
            height: { type: "integer", default: 480 }
        },
        edit: function ({ attributes, setAttributes }) {
            const props = wp.blockEditor.useBlockProps();
            const source = attributes.url.trim();
            const height = attributes.height >= 220 && attributes.height <= 1600 ? attributes.height : 480;

            return element("div", props,
                element(wp.components.TextControl, {
                    label: labels.url,
                    value: attributes.url,
                    onChange: (url) => setAttributes({ url })
                }),
                element(wp.components.TextControl, {
                    label: labels.height,
                    type: "number",
                    min: 220,
                    max: 1600,
                    value: attributes.height,
                    onChange: (value) => setAttributes({ height: Number.parseInt(value, 10) || 480 })
                }),
                urlPattern.test(source) && source === attributes.url
                    ? element("iframe", { src: source, title: labels.preview, width: "100%", height, referrerPolicy: "no-referrer", style: { border: 0 } })
                    : element("p", null, labels.empty)
            );
        },
        save: function () { return null; }
    });
})(window.wp);
