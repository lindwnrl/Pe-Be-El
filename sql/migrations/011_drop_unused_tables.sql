-- Migration 011: drop the three tables that were never written to.
--
-- `pembayaran`, `bahan` and `detail_bahan` were modelled from the full business
-- process but descoped from v1.0: payments are settled at the counter, and raw
-- ingredient inventory was never built. No query in the application reads or
-- writes them — they held zero rows for the life of the project.
--
-- A table that nothing writes is not neutral: it looks like a feature, invites
-- queries against empty results, and has to be explained in every schema review.
-- The definitions remain in git history (and in migration 001-009) if the
-- features are ever built.
--
-- Drop order follows the foreign keys: detail_bahan -> bahan.
-- Safe to run twice.

DROP TABLE IF EXISTS detail_bahan;
DROP TABLE IF EXISTS bahan;
DROP TABLE IF EXISTS pembayaran;
