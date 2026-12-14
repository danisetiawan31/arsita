<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Local-only signing key, so local tokens are never valid on a real server.
$config['qr_secret'] = getenv('QR_SECRET') ?: 'local-development-only-qr-secret';
