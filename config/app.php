<?php
// Base URL of the app inside XAMPP htdocs (no trailing slash)
const BASE_URL = '/pharmacy';
const SESSION_NAME = 'pharmacy_sess';
const MAX_LOGIN_ATTEMPTS = 5;      // per email/IP
const LOCKOUT_MINUTES = 15;
date_default_timezone_set('Africa/Dar_es_Salaam');
// Set APP_DEBUG to false on a live server so visitors never see error details
const APP_DEBUG = true;
const SESSION_IDLE_MINUTES = 120;   // automatic log out after this much inactivity
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');
