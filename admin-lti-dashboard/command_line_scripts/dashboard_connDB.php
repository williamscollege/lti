<?php
	// MySQL connection string

	// database (determined by config settings)
	mysqli_report(MYSQLI_REPORT_OFF); // PHP 8.1+: keep PHP 7 behavior (mysqli now throws by default)
	$connString = mysqli_connect(LTI_DB_HOST, LTI_DB_USERNAME, LTI_DB_PASSWORD, LTI_DB_NAME) or
	die("Sorry! You lack proper authentication to the live database.");

