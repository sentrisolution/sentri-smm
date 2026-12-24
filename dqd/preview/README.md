# dqd.az yeni sayt: dizayn önizləməsi

`index.html` tək fayldır, brauzerdə açılır. Məzmun dqd.az-ın ictimai API-sindən və say PDF-lərindən götürülüb.
Bu, PHP/MySQL versiya deyil: admin paneldəki dəyişikliklər yalnız yaddaşda qalır, səhifə yenilənəndə itir.

- `src/`: dizayn və məntiq
- `extract_headers.py`, `extract_meta.py`: say PDF-lərinin mətnindən məqalə metadatası
- `collect.py`: yazılar, şəkillər və məqalələrdən `data.json`
- `extract_langs.py`, `merge_langs.py`: PDF-lərdəki rusca, türkcə və ingiliscə başlıq/xülasələr -> `data.json`
- `src/i18n.js`: sayt və admin panelin AZ/EN/RU/TR lüğəti
- `build.py`: `data.json` + `src/` -> `index.html`
