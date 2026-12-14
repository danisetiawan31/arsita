<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Local-only signing keys, so local tokens are never valid on a real server.
$config['qr_secret'] = getenv('QR_SECRET') ?: 'local-development-only-qr-secret';
$config['jwt_secret'] = getenv('JWT_SECRET') ?: 'local-development-only-jwt-secret';
$config['pin_pepper'] = getenv('PIN_PEPPER') ?: 'local-development-only-pin-pepper';
