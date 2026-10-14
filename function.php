<?php
// 1.2.0: date_default_timezone_set('Asia/Jakarta') dihapus — WordPress mengharuskan zona waktu PHP = UTC;
// mengubahnya menggeser waktu di plugin lain. Gunakan current_time()/wp_date() bila perlu WIB.

// Define CPT slug (must be <= 20 chars per WP schema)
if ( ! defined( 'APIVRO_ELNOTIFY_CPT' ) ) {
    define( 'APIVRO_ELNOTIFY_CPT', 'apivro_elnotify_fmt' );
}

/** URL halaman admin saat ini (aman di WP-Cron/CLI yang tidak punya HTTP_HOST). */
function apivro_elnotify_current_url() {
    if ( empty( $_SERVER['HTTP_HOST'] ) ) {
        return admin_url( 'admin.php?page=apivro-elnotif' );
    }
    $scheme = is_ssl() ? 'https' : 'http';
    return $scheme . '://' . $_SERVER['HTTP_HOST'] . ( isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '' );
}

/** "08xx, 62xx, 1203…@g.us" → daftar penerima ternormalisasi (dipisah koma/baris baru). */
function apivro_elnotify_normalize_recipients( $input ) {
    $out = array();
    foreach ( preg_split( '/[\s,;]+/', (string) $input ) as $r ) {
        $r = trim( $r );
        if ( $r === '' ) {
            continue;
        }
        if ( substr( $r, -5 ) === '@g.us' ) {
            $out[] = preg_replace( '/[^0-9@.gus-]/', '', $r );
            continue;
        }
        $n = preg_replace( '/[^0-9]/', '', $r );
        if ( substr( $n, 0, 1 ) === '0' ) {
            $n = '62' . substr( $n, 1 );
        }
        if ( $n !== '' ) {
            $out[] = $n;
        }
    }
    return implode( ',', array_unique( $out ) );
}

function apivro_elnotify_menu(){
    // Parent menu opens the list page (Semua Formulir)
    add_menu_page(
        'NgirimWA ElNotify',
        'NgirimWA ElNotify',
        'manage_options',
        'apivro-elnotif',
        'apivro_elnotify_render_list',
        // Ganti icon sidebar menjadi icon broadcast/megaphone
        'dashicons-megaphone'
    );

    // Submenus: List (same slug as parent to show under parent), Add, Settings
    add_submenu_page(
        'apivro-elnotif',
        'Semua Formulir',
        'Semua Formulir',
        'manage_options',
        'apivro-elnotif',
        'apivro_elnotify_render_list'
    );
    add_submenu_page(
        'apivro-elnotif',
        'Tambah Formulir',
        'Tambah Formulir',
        'manage_options',
        'apivro-elnotif-add',
        'apivro_elnotify_render_add_form'
    );
    // Restore Settings submenu for managing API key
    add_submenu_page(
        'apivro-elnotif',
        'Settings',
        'Settings',
        'manage_options',
        'apivro-elnotif-settings',
        'apivro_elnotify_render_settings'
    );
}

// Back-compat: redirect old slug to new slug
// (Removed) Back-compat redirect untuk slug lama dihapus agar tidak ada jejak nama yang usang.

// Register lightweight CPT to store form templates safely
function apivro_elnotify_register_cpt() {
    $labels = array(
        'name'               => 'ElNotify Forms',
        'singular_name'      => 'ElNotify Form',
        'menu_name'          => 'ElNotify Forms',
        'name_admin_bar'     => 'ElNotify Form',
    );
    $args = array(
        'labels'             => $labels,
        'public'             => false,
        'exclude_from_search'=> true,
        'publicly_queryable' => false,
        'show_ui'            => false,
        'show_in_menu'       => false,
        'show_in_nav_menus'  => false,
        'show_in_admin_bar'  => false,
        'show_in_rest'       => false,
        'supports'           => array( 'title' ),
        'capability_type'    => 'post',
        'map_meta_cap'       => true,
    );
    register_post_type( APIVRO_ELNOTIFY_CPT, $args );
}
add_action( 'init', 'apivro_elnotify_register_cpt' );


// A send custom WebHook
add_action( 'elementor_pro/forms/new_record', function( $record, $handler ) {
    //make sure its our form
    $form_name = $record->get_form_settings( 'form_name' );
    
    // Find existing form config by meta (preferred). This allows multiple templates across different forms.
    $configs = get_posts( array(
        'post_type'      => APIVRO_ELNOTIFY_CPT,
        'posts_per_page' => 1,
        'meta_query'     => array(
            array(
                'key'   => '_apivro_elnotify_form',
                'value' => $form_name,
                'compare' => '='
            )
        )
    ) );
    $cekPost = ! empty( $configs ) ? $configs[0] : null;
    // Tidak ada fallback ke slug lama; gunakan CPT APIVRO_ELNOTIFY_CPT secara konsisten.
    if ( ! $cekPost ) {
        return;
    }

    // Settings
    $api_key        = get_option( 'apivro_elnotify_api_key' );
    $postid         = $cekPost->ID;
    // Read only new meta keys (legacy keys telah dihapus melalui migrasi)
    $nomor          = get_post_meta( $postid, '_apivro_elnotify_whatsapp', true );
    // Normalisasi agar kompatibel jika data lama menyimpan dengan []
    $nomor          = apivro_elnotify_normalize_field_id( $nomor );
    $pesan          = get_post_meta( $postid, '_apivro_elnotify_pesan', true );
    $nomor_admin    = get_post_meta( $postid, '_apivro_elnotify_nomor_admin', true );
    $pesan_admin    = get_post_meta( $postid, '_apivro_elnotify_pesan_admin', true );

    $raw_fields = $record->get( 'fields' );
    $fields = [];
    foreach ( $raw_fields as $id => $field ) {
        $fields[ $id ] = $field['value'];

        if ( $id == $nomor ) {
            $nomor = $field['value'];
        }

        $pesan = str_replace("[".$id."]", $field['value'], $pesan);
        $pesan_admin = str_replace("[".$id."]", $field['value'], $pesan_admin);
    }
	
	$nomor = preg_replace("/[^0-9]/", "", $nomor);
    if(substr(trim($nomor), 0, 2)=='08'){
        $nomor = '62'.substr(trim($nomor), 1);
    }
	
    $ref = 'EF-' . substr( preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $form_name ), 0, 60 );
    apivro_elnotify_send_message( $api_key, $nomor, $pesan, $ref );
    foreach ( explode( ',', apivro_elnotify_normalize_recipients( $nomor_admin ) ) as $admin_recipient ) {
        apivro_elnotify_send_message( $api_key, $admin_recipient, $pesan_admin, $ref );
    }

    $output['result'] = "Success";
    $handler->add_response_data(true, $output);

}, 10, 2 );


// Old entry remains for backward-compat (redirect handled below), new renderers per submenu
function apivro_elnotify_render_list(){
    apivro_elnotify_setting_menu();
    include( APIVRO_ELNOTIFY_PATH . 'pages/list.php' );
}

function apivro_elnotify_render_add_form(){
    apivro_elnotify_setting_menu();
    include( APIVRO_ELNOTIFY_PATH . 'pages/add-form.php' );
}

// Optional: still expose settings renderer via direct access if needed (no menu)
function apivro_elnotify_render_settings(){
    apivro_elnotify_setting_menu();
    include( APIVRO_ELNOTIFY_PATH . 'pages/settings.php' );
}

function apivro_elnotify_setting_menu(){
    $balik     = apivro_elnotify_hapus_parameter( apivro_elnotify_current_url(), array( 'id', 'action', 'menu' ) );
    // Halaman daftar utama plugin
    $list_url  = admin_url( 'admin.php?page=apivro-elnotif' );

    // Explicit capability hardening: only admins (manage_options) may process save/delete here
    if ( ! current_user_can( 'manage_options' ) ) {
        return; // Do not process any admin mutations if user lacks capability
    }

    // Save API key in a WP-standards option name (with nonce)
    if ( isset( $_POST['apivro_elnotify_api_key'] ) ) {
        if ( ! isset( $_POST['apivro_elnotify_nonce'] ) || ! wp_verify_nonce( $_POST['apivro_elnotify_nonce'], 'apivro_elnotify_update_api_key' ) ) {
            apivro_elnotify_settings_notice_failed( 'Sesi tidak valid (nonce).' );
        } else {
            $value = sanitize_text_field( $_POST['apivro_elnotify_api_key'] );
            if ( strpos( $value, '*' ) === false ) {
                update_option( 'apivro_elnotify_api_key', $value );
                apivro_elnotify_resume();
                $check = apivro_elnotify_request( 'GET', '/devices/status', null, $value );
                if ( $check['ok'] && isset( $check['data']['status'] ) && $check['data']['status'] === 'connected' ) {
                    apivro_elnotify_add_notice( 'Kunci API berhasil disimpan. Perangkat terhubung.', 'success' );
                } elseif ( $check['ok'] ) {
                    apivro_elnotify_add_notice( 'Kunci API tersimpan, tetapi perangkat belum terhubung. Hubungkan ulang di dashboard NgirimWA.', 'warning' );
                } else {
                    apivro_elnotify_add_notice( 'Kunci API tersimpan, tetapi ditolak NgirimWA: ' . apivro_elnotify_describe_error( $check ), 'error' );
                }
            }
        }
    }

    if ( isset( $_POST['apivro_elnotify_add_form'] ) ) {
        // Nonce verification for secure save
        if ( ! isset( $_POST['apivro_elnotify_nonce'] ) || ! wp_verify_nonce( $_POST['apivro_elnotify_nonce'], 'apivro_elnotify_save_form' ) ) {
            return apivro_elnotify_settings_notice_failed( 'Sesi tidak valid (nonce).' );
        }
        $nama_form      = sanitize_text_field( $_POST['apivro_elnotify_form'] );
        $key_whatsapp   = sanitize_text_field( $_POST['apivro_elnotify_whatsapp'] );
        // Normalisasi: boleh input [nomor_whatsapp] atau nomor_whatsapp – simpan tanpa tanda []
        $key_whatsapp   = apivro_elnotify_normalize_field_id( $key_whatsapp );
        $format_pesan   = sanitize_textarea_field( $_POST['apivro_elnotify_pesan'] );
        $nomor_admin    = apivro_elnotify_normalize_recipients( sanitize_text_field( $_POST['apivro_elnotify_nomor_admin'] ) );
        $pesan_admin    = sanitize_textarea_field( $_POST['apivro_elnotify_pesan_admin'] );

        $aksi           = ((isset($_GET['action']) and $_GET['action'] == "edit") ? true : false);

        if ( empty( $nama_form ) || empty( $key_whatsapp ) || empty( $format_pesan ) || empty( $nomor_admin ) || empty( $pesan_admin ) ) {
            return apivro_elnotify_settings_notice_failed( 'Isi semua data' );
        }

        if ( $aksi == false ) {

            // Prevent duplicate template for the same form name
            $cekName = get_posts( array(
                'post_type'      => APIVRO_ELNOTIFY_CPT,
                'posts_per_page' => 1,
                'meta_query'     => array(
                    array(
                        'key'   => '_apivro_elnotify_form',
                        'value' => $nama_form,
                        'compare' => '='
                    )
                )
            ) );
            if ( ! empty( $cekName ) ) {
                return apivro_elnotify_settings_notice_failed( 'Nama Form Sudah Terdaftar' );
            }

            // Insert as lightweight post first (without meta) for maximum reliability,
            // then add meta in a separate step.
            $buat_post = array(
                'post_type'     => APIVRO_ELNOTIFY_CPT,
                'post_title'    => wp_strip_all_tags( $nama_form ),
                // Jangan set post_name manual agar WP membuat slug unik otomatis
                'post_author'   => get_current_user_id(),
                'post_status'   => 'publish',
            );
            // Request detailed error messages from wp_insert_post.
            $postid = wp_insert_post( $buat_post, true );

            if ( is_wp_error( $postid ) ) {
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    error_log( 'NgirimWA ElNotify: wp_insert_post error => ' . $postid->get_error_message() );
                }
                return apivro_elnotify_settings_notice_failed( 'Gagal proses data: ' . esc_html( $postid->get_error_message() ) );
            }
            if ( empty( $postid ) ) {
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    error_log( 'NgirimWA ElNotify: wp_insert_post returned empty ID.' );
                }
                return apivro_elnotify_settings_notice_failed( 'Gagal proses data: ID kosong dari wp_insert_post' );
            }

            // Add meta only after successful insert
            update_post_meta( $postid, '_apivro_elnotify_form', $nama_form );
            update_post_meta( $postid, '_apivro_elnotify_whatsapp', $key_whatsapp );
            update_post_meta( $postid, '_apivro_elnotify_pesan', $format_pesan );
            update_post_meta( $postid, '_apivro_elnotify_nomor_admin', $nomor_admin );
            update_post_meta( $postid, '_apivro_elnotify_pesan_admin', $pesan_admin );

            apivro_elnotify_add_notice( 'Formulir baru berhasil disimpan.', 'success' );
            return apivro_elnotify_redirect( $list_url );

        } elseif ( $aksi == true ) {

            $idpost = (int) $_GET['id'];
            $getPost = get_post($idpost);
            
            if ( !$getPost ) {
                return apivro_elnotify_redirect( $balik ); exit;
            }

            // Update post title and meta
            wp_update_post( array( 'ID' => $idpost, 'post_title' => $nama_form ) );
            update_post_meta( $idpost, '_apivro_elnotify_form', $nama_form );
            update_post_meta( $idpost, '_apivro_elnotify_whatsapp', $key_whatsapp );
            update_post_meta( $idpost, '_apivro_elnotify_pesan', $format_pesan );
            update_post_meta( $idpost, '_apivro_elnotify_nomor_admin', $nomor_admin );
            update_post_meta( $idpost, '_apivro_elnotify_pesan_admin', $pesan_admin );

            // Catat pesan sukses lalu redirect ke halaman daftar
            apivro_elnotify_add_notice( 'Formulir berhasil diperbarui.', 'success' );
            return apivro_elnotify_redirect( $list_url );
            
        }

    } elseif ( isset($_GET['id']) and isset($_GET['action']) ) {

        $aksi           = ((isset($_GET['action'])) ? $_GET['action'] : "");
        $menu           = ((isset($_GET['menu'])) ? $_GET['menu'] : "");

        $idpost = (int) $_GET['id'];
        $getPost = get_post($idpost);
        
        if ( !$getPost ) {
            return apivro_elnotify_redirect( $balik ); exit;
        }

        if ( $aksi == 'hapus' and $menu == 'update-form' ) {
            // Verify delete nonce for safety
            if ( ! isset( $_GET['del_nonce'] ) || ! wp_verify_nonce( $_GET['del_nonce'], 'apivro_elnotify_delete_' . $idpost ) ) {
                return apivro_elnotify_settings_notice_failed( 'Sesi tidak valid (nonce hapus).' );
            }
            // Double-check capability before destructive action
            if ( ! current_user_can( 'manage_options' ) ) {
                return apivro_elnotify_settings_notice_failed( 'Anda tidak memiliki izin untuk menghapus.' );
            }
            wp_delete_post($idpost);
            delete_post_meta( $idpost, '_apivro_elnotify_form', true );
            delete_post_meta( $idpost, '_apivro_elnotify_whatsapp', true );
            delete_post_meta( $idpost, '_apivro_elnotify_pesan', true );
            delete_post_meta( $idpost, '_apivro_elnotify_nomor_admin', true );
            delete_post_meta( $idpost, '_apivro_elnotify_pesan_admin', true );
            // Catat pesan sukses lalu redirect ke halaman daftar
            apivro_elnotify_add_notice( 'Formulir berhasil dihapus.', 'success' );
            return apivro_elnotify_redirect( $list_url );
        }

    }
}

// Tidak ada enqueue CSS/JS khusus admin yang digunakan saat ini.
// Bersihkan hook admin_enqueue_scripts yang tidak terpakai untuk menjaga kebersihan kode.

// Normalize Elementor field id (mendukung format dengan atau tanpa tanda kurung).
// Contoh: "[nomor_whatsapp]" -> "nomor_whatsapp"
function apivro_elnotify_normalize_field_id( $id ) {
    if ( ! is_string( $id ) ) {
        return '';
    }
    $id = trim( $id );
    if ( $id === '' ) {
        return '';
    }
    if ( $id[0] === '[' && substr( $id, -1 ) === ']' ) {
        $id = substr( $id, 1, -1 );
    }
    return $id;
}

/**
 * Request ke API NgirimWA v1 → array ok, http, code, message, data, retry_after.
 */
function apivro_elnotify_request( $method, $path, $body = null, $api_key = null ) {
    $api_key = trim( (string) ( $api_key === null ? get_option( 'apivro_elnotify_api_key', '' ) : $api_key ) );
    $res = function ( $ok, $http, $code, $message, $data = array(), $retry_after = 0 ) {
        return compact( 'ok', 'http', 'code', 'message', 'data', 'retry_after' );
    };
    if ( $api_key === '' ) {
        return $res( false, 0, 'api_key_missing', 'API Key belum diisi.' );
    }
    $args = array(
        'method'  => $method,
        // Formulir menunggu request ini; jangan sampai pengunjung menunggu 30 detik.
        'timeout' => 10,
        'headers' => array( 'x-api-key' => $api_key, 'Accept' => 'application/json' ),
    );
    if ( $body !== null ) {
        $args['headers']['Content-Type'] = 'application/json';
        $args['body'] = wp_json_encode( $body );
        $args['data_format'] = 'body';
    }
    $base = apply_filters( 'apivro_elnotify_api_base_url', 'https://dash.ngirimwa.com/api/v1' );
    $response = wp_remote_request( $base . $path, $args );
    if ( is_wp_error( $response ) ) {
        return $res( false, 0, 'network_error', $response->get_error_message() );
    }
    $http = (int) wp_remote_retrieve_response_code( $response );
    $json = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( ! is_array( $json ) ) {
        return $res( false, $http, 'invalid_response', 'HTTP ' . $http );
    }
    $ok = $http >= 200 && $http < 300 && ! empty( $json['success'] );
    $code = isset( $json['details']['code'] ) ? (string) $json['details']['code'] : ( $ok ? 'ok' : 'http_' . $http );
    return $res( $ok, $http, $code, isset( $json['message'] ) ? (string) $json['message'] : '', isset( $json['data'] ) && is_array( $json['data'] ) ? $json['data'] : array(), absint( wp_remote_retrieve_header( $response, 'retry-after' ) ) );
}

/** Error yang tidak akan berhasil walau diulang → pengiriman dijeda sampai admin memperbaiki. */
function apivro_elnotify_pause_codes() {
    return array( 'api_key_missing', 'invalid_api_key', 'api_key_inactive', 'subscription_inactive', 'account_suspended', 'device_logged_out', 'device_required', 'quota_exceeded' );
}

function apivro_elnotify_paused() {
    $p = get_option( 'apivro_elnotify_paused' );
    return is_array( $p ) ? $p : null;
}

function apivro_elnotify_resume() {
    delete_option( 'apivro_elnotify_paused' );
}

function apivro_elnotify_describe_error( $result ) {
    $known = array(
        'api_key_missing'       => 'API Key belum diisi.',
        'invalid_api_key'       => 'API Key tidak valid atau sudah dihapus. Buat key baru di dashboard NgirimWA.',
        'api_key_inactive'      => 'API Key nonaktif. Aktifkan di dashboard NgirimWA.',
        'subscription_inactive' => 'Langganan NgirimWA tidak aktif.',
        'account_suspended'     => 'Akun NgirimWA ditangguhkan. Hubungi support.',
        'device_logged_out'     => 'Perangkat WhatsApp sudah keluar. Scan ulang QR di dashboard NgirimWA.',
        'device_required'       => 'API Key ini tidak terhubung ke perangkat.',
        'quota_exceeded'        => 'Kuota pesan bulan ini habis.',
        'network_error'         => 'Tidak bisa menghubungi NgirimWA.',
    );
    return isset( $known[ $result['code'] ] ) ? $known[ $result['code'] ] : ( $result['message'] !== '' ? $result['message'] : $result['code'] );
}

function apivro_elnotify_send_message( $api_key, $to, $message, $ref_id = '' ) {
    if ( empty( $api_key ) || empty( $to ) || empty( $message ) ) {
        return false;
    }
    if ( apivro_elnotify_paused() ) {
        return false; // tidak membanjiri API dengan request yang pasti ditolak
    }
    $body = array( 'to' => sanitize_text_field( $to ), 'message' => $message );
    if ( $ref_id !== '' ) {
        $body['ref_id'] = $ref_id;
    }
    $result = apivro_elnotify_request( 'POST', '/messages/send', $body, $api_key );
    if ( $result['ok'] ) {
        return true;
    }
    if ( in_array( $result['code'], apivro_elnotify_pause_codes(), true ) ) {
        update_option( 'apivro_elnotify_paused', array(
            'code'    => $result['code'],
            'message' => apivro_elnotify_describe_error( $result ),
            'time'    => current_time( 'mysql' ),
        ), false );
    }
    if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
        error_log( 'NgirimWA ElNotify: gagal kirim ke ' . $to . ' (' . $result['code'] . '): ' . $result['message'] );
    }
    return false;
}

add_action( 'admin_notices', function () {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $p = apivro_elnotify_paused();
    if ( ! $p ) {
        return;
    }
    printf(
        '<div class="notice notice-error"><p><strong>NgirimWA ElNotify dijeda:</strong> %1$s Simpan ulang Kunci API di <a href="%2$s">Settings</a> setelah diperbaiki.</p></div>',
        esc_html( $p['message'] ),
        esc_url( admin_url( 'admin.php?page=apivro-elnotif-settings' ) )
    );
} );

// Flash-notice: simpan pesan sementara untuk ditampilkan sekali di admin
function apivro_elnotify_add_notice( $message, $type = 'success' ) {
    $uid = get_current_user_id();
    if ( ! $uid ) { $uid = 0; }
    $key = 'apivro_elnotify_notice_' . $uid;
    $notices = get_transient( $key );
    if ( ! is_array( $notices ) ) { $notices = array(); }
    $notices[] = array(
        'message' => (string) $message,
        'type'    => in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) ? $type : 'success',
    );
    // Simpan maksimal 1 menit; cukup untuk siklus redirect
    set_transient( $key, $notices, MINUTE_IN_SECONDS );
}

// Back-compat: panggilan lama akan diarahkan ke flash notice sukses berbahasa Indonesia
function apivro_elnotify_settings_notice( $req = null ) {
    $prefix = $req === null ? 'Tersimpan' : $req;
    $suffix = 'berhasil.';
    apivro_elnotify_add_notice( $prefix . ' ' . $suffix, 'success' );
}

function apivro_elnotify_settings_notice_failed( $error = null ) {
    $message = $error === null ? esc_html__( 'Failed', 'apivro-elnotify' ) : esc_html( $error );
    echo '<div class="notice notice-error is-dismissible"><p>' . $message . '</p></div>';
}

function apivro_elnotify_hapus_parameter($url, $param){
    $parse1 = parse_url($url);
    parse_str($parse1['query'], $parse);
    foreach ($parse as $key => $value) {
        if (in_array($key, $param)) {
            unset($parse[$key]);
        }
    }
    $string = http_build_query($parse);

    return $parse1['scheme']."://".$parse1['host'].$parse1['path']."?".$string; 
}

// Tampilkan semua flash notice yang tersimpan (sekali tampil), dipanggil otomatis di admin
add_action( 'admin_notices', function(){
    $uid = get_current_user_id();
    if ( ! $uid ) { $uid = 0; }
    $key = 'apivro_elnotify_notice_' . $uid;
    $notices = get_transient( $key );
    if ( is_array( $notices ) && ! empty( $notices ) ) {
        foreach ( $notices as $n ) {
            $type = isset( $n['type'] ) ? $n['type'] : 'success';
            $msg  = isset( $n['message'] ) ? $n['message'] : '';
            echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
        }
        delete_transient( $key );
    }
} );

function apivro_elnotify_redirect( $url ) {
    // Validasi tujuan redirect untuk mencegah open redirect
    $fallback = admin_url( 'admin.php?page=apivro-elnotif' );
    $safe_url = wp_validate_redirect( $url, $fallback );
    // Jika header belum dikirim, gunakan wp_redirect agar kompatibel dengan older WP dan tambahkan exit segera.
    if ( ! headers_sent() ) {
        wp_redirect( $safe_url );
        exit;
    }
    // Jika header sudah dikirim (mis. admin sudah menghasilkan output), gunakan redirect sisi-klien.
    echo '<script>window.location.replace(' . wp_json_encode( $safe_url ) . ');</script>';
    echo '<noscript><meta http-equiv="refresh" content="0;url=' . esc_url( $safe_url ) . '"></noscript>';
    exit;
}
