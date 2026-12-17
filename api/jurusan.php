<?php

require_once "../config.php";
require_once "../helpers/response.php";

$method = $_SERVER['REQUEST_METHOD'];

/**
 * Helper lokal untuk memvalidasi ID numerik positif
 */
function parsePositiveId($rawId): ?int
{
    if ($rawId === null || filter_var($rawId, FILTER_VALIDATE_INT) === false) {
        return null;
    }
    $id = (int) $rawId;
    return $id > 0 ? $id : null;
}

/**
 * Helper lokal untuk membaca dan memvalidasi body JSON
 */
function getJsonInput(): ?array
{
    $rawBody = file_get_contents('php://input');
    if ($rawBody === false || trim($rawBody) === '') {
        return null;
    }

    $decoded = json_decode($rawBody, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        return null;
    }

    return $decoded;
}

switch ($method) {
    case 'GET':
        // 1. GET by ID (jurusan.php?id=<id>)
        if (isset($_GET['id'])) {
            $id = parsePositiveId($_GET['id']);
            if ($id === null) {
                sendResponse(false, "id tidak valid", null, 400);
            }

            $q = "SELECT id, kode_jurusan, nama_jurusan, fakultas FROM jurusan WHERE id = ?";
            $stmt = mysqli_prepare($koneksi, $q);
            if (!$stmt) {
                sendResponse(false, "query gagal: " . mysqli_error($koneksi), null, 500);
            }

            mysqli_stmt_bind_param($stmt, 'i', $id);
            if (!mysqli_stmt_execute($stmt)) {
                sendResponse(false, "query gagal: " . mysqli_stmt_error($stmt), null, 500);
            }

            $r = mysqli_stmt_get_result($stmt);
            $data = $r ? mysqli_fetch_assoc($r) : null;
            if (!$data) {
                sendResponse(false, "jurusan tidak ditemukan", null, 404);
            }

            sendResponse(true, "berhasil", $data, 200);
        }

        // 2. GET by search (jurusan.php?search=<key>)
        if (isset($_GET['search'])) {
            $keyword = trim((string) $_GET['search']);
            $escapedKeyword = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword);
            $likeKeyword = '%' . $escapedKeyword . '%';

            $q = "SELECT id, kode_jurusan, nama_jurusan, fakultas
                  FROM jurusan
                  WHERE kode_jurusan LIKE ? OR nama_jurusan LIKE ? OR fakultas LIKE ?
                  ORDER BY id DESC";

            $stmt = mysqli_prepare($koneksi, $q);
            if (!$stmt) {
                sendResponse(false, "query gagal: " . mysqli_error($koneksi), null, 500);
            }

            mysqli_stmt_bind_param($stmt, 'sss', $likeKeyword, $likeKeyword, $likeKeyword);
            if (!mysqli_stmt_execute($stmt)) {
                sendResponse(false, "query gagal: " . mysqli_stmt_error($stmt), null, 500);
            }

            $r = mysqli_stmt_get_result($stmt);
            $data = [];
            if ($r) {
                while ($row = mysqli_fetch_assoc($r)) {
                    $data[] = $row;
                }
            }

            sendResponse(true, "berhasil", $data, 200);
        }

        // 3. GET ALL (jurusan.php)
        $q = "SELECT id, kode_jurusan, nama_jurusan, fakultas FROM jurusan ORDER BY id DESC";
        $r = mysqli_query($koneksi, $q);

        if (!$r) {
            sendResponse(false, "query gagal: " . mysqli_error($koneksi), null, 500);
        }

        $data = [];
        while ($row = mysqli_fetch_assoc($r)) {
            $data[] = $row;
        }

        sendResponse(true, "berhasil", $data, 200);
        break;

    case 'POST':
        $input = getJsonInput();
        if ($input === null) {
            sendResponse(false, 'format JSON tidak valid atau body kosong', null, 400);
        }

        $kode_jurusan = isset($input['kode_jurusan']) ? trim((string) $input['kode_jurusan']) : '';
        $nama_jurusan = isset($input['nama_jurusan']) ? trim((string) $input['nama_jurusan']) : '';
        $fakultas     = isset($input['fakultas']) ? trim((string) $input['fakultas']) : '';

        if ($kode_jurusan === '' || $nama_jurusan === '' || $fakultas === '') {
            sendResponse(false, 'field kode_jurusan, nama_jurusan, fakultas tidak boleh kosong', null, 400);
        }

        // Cek duplikat kode_jurusan atau nama_jurusan
        $stmtDup = mysqli_prepare($koneksi, 'SELECT id FROM jurusan WHERE kode_jurusan = ? OR nama_jurusan = ?');
        if (!$stmtDup) {
            sendResponse(false, 'query gagal: ' . mysqli_error($koneksi), null, 500);
        }
        mysqli_stmt_bind_param($stmtDup, 'ss', $kode_jurusan, $nama_jurusan);
        if (!mysqli_stmt_execute($stmtDup)) {
            sendResponse(false, 'query gagal: ' . mysqli_stmt_error($stmtDup), null, 500);
        }
        $resDup = mysqli_stmt_get_result($stmtDup);
        if ($resDup && mysqli_num_rows($resDup) > 0) {
            sendResponse(false, 'kode atau nama jurusan sudah terdaftar', null, 409);
        }

        // Simpan data baru
        $q = 'INSERT INTO jurusan (kode_jurusan, nama_jurusan, fakultas) VALUES (?, ?, ?)';
        $stmtInsert = mysqli_prepare($koneksi, $q);
        if (!$stmtInsert) {
            sendResponse(false, 'query gagal: ' . mysqli_error($koneksi), null, 500);
        }
        mysqli_stmt_bind_param($stmtInsert, 'sss', $kode_jurusan, $nama_jurusan, $fakultas);

        if (mysqli_stmt_execute($stmtInsert)) {
            sendResponse(true, 'data tersimpan', [
                'id'           => mysqli_insert_id($koneksi),
                'kode_jurusan' => $kode_jurusan,
                'nama_jurusan' => $nama_jurusan,
                'fakultas'     => $fakultas,
            ], 201);
        } else {
            sendResponse(false, 'query gagal: ' . mysqli_stmt_error($stmtInsert), null, 500);
        }
        break;

    case 'PUT':
        $input = getJsonInput();
        if ($input === null) {
            sendResponse(false, 'format JSON tidak valid atau body kosong', null, 400);
        }

        // Ambil id dari query string (?id=...), fallback ke body JSON jika ada
        $id = parsePositiveId($_GET['id'] ?? ($input['id'] ?? null));
        if ($id === null) {
            sendResponse(false, 'id wajib diisi dengan angka valid', null, 400);
        }

        $kode_jurusan = isset($input['kode_jurusan']) ? trim((string) $input['kode_jurusan']) : '';
        $nama_jurusan = isset($input['nama_jurusan']) ? trim((string) $input['nama_jurusan']) : '';
        $fakultas     = isset($input['fakultas']) ? trim((string) $input['fakultas']) : '';

        if ($kode_jurusan === '' || $nama_jurusan === '' || $fakultas === '') {
            sendResponse(false, 'field kode_jurusan, nama_jurusan, fakultas tidak boleh kosong', null, 400);
        }

        // Cek apakah jurusan ada
        $stmtCek = mysqli_prepare($koneksi, 'SELECT id FROM jurusan WHERE id = ?');
        if (!$stmtCek) {
            sendResponse(false, 'query gagal: ' . mysqli_error($koneksi), null, 500);
        }
        mysqli_stmt_bind_param($stmtCek, 'i', $id);
        if (!mysqli_stmt_execute($stmtCek)) {
            sendResponse(false, 'query gagal: ' . mysqli_stmt_error($stmtCek), null, 500);
        }
        $resCek = mysqli_stmt_get_result($stmtCek);
        if (!$resCek || mysqli_num_rows($resCek) === 0) {
            sendResponse(false, 'jurusan tidak ditemukan', null, 404);
        }

        // Cek duplikat kode_jurusan atau nama_jurusan pada record lain
        $stmtDup = mysqli_prepare($koneksi, 'SELECT id FROM jurusan WHERE (kode_jurusan = ? OR nama_jurusan = ?) AND id != ?');
        if (!$stmtDup) {
            sendResponse(false, 'query gagal: ' . mysqli_error($koneksi), null, 500);
        }
        mysqli_stmt_bind_param($stmtDup, 'ssi', $kode_jurusan, $nama_jurusan, $id);
        if (!mysqli_stmt_execute($stmtDup)) {
            sendResponse(false, 'query gagal: ' . mysqli_stmt_error($stmtDup), null, 500);
        }
        $resDup = mysqli_stmt_get_result($stmtDup);
        if ($resDup && mysqli_num_rows($resDup) > 0) {
            sendResponse(false, 'kode atau nama jurusan sudah terdaftar', null, 409);
        }

        // Update data jurusan
        $q = 'UPDATE jurusan SET kode_jurusan = ?, nama_jurusan = ?, fakultas = ? WHERE id = ?';
        $stmtUpdate = mysqli_prepare($koneksi, $q);
        if (!$stmtUpdate) {
            sendResponse(false, 'query gagal: ' . mysqli_error($koneksi), null, 500);
        }
        mysqli_stmt_bind_param($stmtUpdate, 'sssi', $kode_jurusan, $nama_jurusan, $fakultas, $id);

        if (mysqli_stmt_execute($stmtUpdate)) {
            sendResponse(true, 'data berhasil diupdate', [
                'id'           => $id,
                'kode_jurusan' => $kode_jurusan,
                'nama_jurusan' => $nama_jurusan,
                'fakultas'     => $fakultas,
            ], 200);
        } else {
            sendResponse(false, 'query gagal: ' . mysqli_stmt_error($stmtUpdate), null, 500);
        }
        break;

    case 'DELETE':
        $input = getJsonInput();
        $id = parsePositiveId($_GET['id'] ?? ($input['id'] ?? null));
        if ($id === null) {
            sendResponse(false, "id wajib diisi dengan angka valid", null, 400);
        }

        // Cek apakah jurusan ada
        $stmtCek = mysqli_prepare($koneksi, "SELECT id FROM jurusan WHERE id = ?");
        if (!$stmtCek) {
            sendResponse(false, "query gagal: " . mysqli_error($koneksi), null, 500);
        }
        mysqli_stmt_bind_param($stmtCek, "i", $id);
        if (!mysqli_stmt_execute($stmtCek)) {
            sendResponse(false, "query gagal: " . mysqli_stmt_error($stmtCek), null, 500);
        }
        $resCek = mysqli_stmt_get_result($stmtCek);
        if (!$resCek || mysqli_num_rows($resCek) === 0) {
            sendResponse(false, "jurusan tidak ditemukan", null, 404);
        }

        // Cek apakah masih dipakai mahasiswa
        $stmtMhs = mysqli_prepare($koneksi, "SELECT id FROM mahasiswa WHERE jurusan_id = ? LIMIT 1");
        if (!$stmtMhs) {
            sendResponse(false, "query gagal: " . mysqli_error($koneksi), null, 500);
        }
        mysqli_stmt_bind_param($stmtMhs, "i", $id);
        if (!mysqli_stmt_execute($stmtMhs)) {
            sendResponse(false, "query gagal: " . mysqli_stmt_error($stmtMhs), null, 500);
        }
        $resMhs = mysqli_stmt_get_result($stmtMhs);
        if ($resMhs && mysqli_num_rows($resMhs) > 0) {
            sendResponse(false, "jurusan tidak bisa dihapus karena masih digunakan mahasiswa", null, 409);
        }

        // Hapus jurusan
        $q = "DELETE FROM jurusan WHERE id = ?";
        $stmtDel = mysqli_prepare($koneksi, $q);
        if (!$stmtDel) {
            sendResponse(false, "query gagal: " . mysqli_error($koneksi), null, 500);
        }
        mysqli_stmt_bind_param($stmtDel, "i", $id);

        if (mysqli_stmt_execute($stmtDel)) {
            sendResponse(true, "data berhasil dihapus", ["id" => $id], 200);
        } else {
            sendResponse(false, "query gagal: " . mysqli_stmt_error($stmtDel), null, 500);
        }
        break;

    default:
        sendResponse(false, "method not allowed", null, 405);
        break;
}