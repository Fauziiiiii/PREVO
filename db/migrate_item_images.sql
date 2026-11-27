-- ============================================
-- Multi-gambar per barang
-- ============================================
CREATE TABLE IF NOT EXISTS item_images (
    id         SERIAL PRIMARY KEY,
    item_id    INTEGER NOT NULL REFERENCES items(id) ON DELETE CASCADE,
    path       VARCHAR(255) NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_item_images_item
    ON item_images(item_id, sort_order);

-- Backfill: foto yang sudah ada di items.image_url → jadi gambar #1 (utama)
INSERT INTO item_images (item_id, path, sort_order)
SELECT id, image_url, 0
FROM items
WHERE image_url IS NOT NULL AND image_url <> ''
  AND NOT EXISTS (
      SELECT 1 FROM item_images ii WHERE ii.item_id = items.id
  );

-- Set semua yang sudah di-backfill ke sort 1 (karena cover = gambar pertama)
UPDATE item_images SET sort_order = 1 WHERE sort_order = 0 AND
  id IN (SELECT MIN(id) FROM item_images GROUP BY item_id);
