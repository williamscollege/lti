<?php

	require_once(dirname(__FILE__) . '/lti_lib.php');
	require_once(dirname(__FILE__) . '/util.php');

	#------------------------------------------------#
	# Fetch AJAX values
	#------------------------------------------------#
	$courseID = htmlentities((isset($_REQUEST["ajaxVal_Course"])) ? util_quoteSmart($_REQUEST["ajaxVal_Course"]) : 0);
	// echo$courseID; exit;
	// $courseID = 123456;
	// $courseID = 1205689;

	#------------------------------------------------#
	# Set API variables
	#------------------------------------------------#
	$apiPathPrefix   = "/api/v1/courses/";
	$apiPathEndpoint = "/enrollments?per_page=100";

	#------------------------------------------------#
	# Validation
	#------------------------------------------------#
	if ($apiPathPrefix == "" || !ctype_digit((string)$courseID) || $courseID <= 0 || $apiPathEndpoint == "") {
		echo "Invalid values for API call received by: 'ajax get enrollments file'. Exiting.";
		exit;
	}

	# Security: only answer for the course this user launched from Canvas (403 otherwise)
	lti_requireLaunchedCourse($courseID);

	#------------------------------------------------#
	# get Course enrollments
	# - The 'per_page' param enables a maximum of 100 users, instead of Canvas' default API behavior that returns 10 users
	# - The 'page' param enables additional page results but requires using the header information to fetch the LINK bookmark for subsequent pages
	#------------------------------------------------#

	# START: LOCAL TESTING
	if ($courseID == 123456) {
		$output = array(
			array('user_id' => 100001, 'login_id' => 'aa1', 'email' => "aa1@acme.edu", 'role' => 'StudentEnrollment', 'section_id' => '300001, 300002', 'full_name' => 'Andy Alligator', 'sortable_name' => 'Alligator, Andy'),
			array('user_id' => 100002, 'login_id' => 'tt1', 'email' => "tt1@acme.edu", 'role' => 'TeacherEnrollment', 'section_id' => '300001', 'full_name' => 'Tony Tiger', 'sortable_name' => 'Tiger, Tony'),
			array('user_id' => 100003, 'login_id' => 'zz1', 'email' => "zz1@acme.edu", 'role' => 'StudentEnrollment', 'section_id' => '300002', 'full_name' => 'Zaney Zebra', 'sortable_name' => 'Zebra, Zaney'),
			array('user_id' => 100004, 'login_id' => 'vm1', 'email' => "vm1@acme.edu", 'role' => 'StudentEnrollment', 'section_id' => '300003', 'full_name' => 'Victor Martinez', 'sortable_name' => 'Martinez, Victor')
		);
		echo json_encode($output);
		exit;
	}
	# END: LOCAL TESTING
	else {
		//##################################################
		# LIVE: Make API calls to Instructure Canvas using Curl commands
		//##################################################

		// Set initial page and boolean condition
		$nextpage = "1"; // initial page is "1", subsequent pages will contain HEADER "LINK" bookmark value
		$data_all = array();

		// create curl resource
		$ch = curl_init();

		// create array to include extra headers in POST or GET request; this is similar to the CURL -H command line switch
		curl_setopt($ch, CURLOPT_HTTPHEADER, array(LTI_TOOL_CONSUMER_AUTH_TOKEN)); //orig code
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, TRUE);
		curl_setopt($ch, CURLOPT_VERBOSE, FALSE); //new
		curl_setopt($ch, CURLOPT_HEADER, TRUE); //new
		curl_setopt($ch, CURLOPT_URL, LTI_TOOL_CONSUMER_URL . $apiPathPrefix . $courseID . $apiPathEndpoint . '&page=' . $nextpage); // construct url
                curl_setopt($ch, CURLOPT_USERAGENT, 'wms_coursemail/1.0 (WilliamsCollege; ats@williams.edu)'); // User-Agent string (dwk2, 7/24/2026)

		//##################################################
		// get course enrollments
		// example: curl -H 'Authorization: Bearer <TOKEN_HERE>' https://williams.instructure.com/api/v1/courses/2876074/enrollments?per_page=100&page=bookmark:WyJTdHVkZW50RW5yb2xsbWVudCIsIkFjb3N0YSwgUGF0cmljaWEiLDQzNDAzMDAxXQ
		// example: curl -H 'Authorization: Bearer <TOKEN_HERE>' https://williams.instructure.com/api/v1/courses/2876074/enrollments -X GET -F per_page=100 -F page=2
		//##################################################

		// container for json output string
		$curl_results = curl_exec($ch);

		$header_size = curl_getinfo( $ch, CURLINFO_HEADER_SIZE );
		$header = substr( $curl_results, 0, $header_size );
		$body = substr( $curl_results, $header_size );

		if ($curl_results === FALSE) {
			// curl_close($ch); // PHP 8.5: curl_close() is a deprecated no-op
			return;
		}

		// Loop to get all page results for courses with > 100 enrollments
		while (preg_match('/^link: (.*)$/im', $header, $matches)) {
			$link_info = $matches[1];
			$links     = explode(',', $link_info);
			$nextpage  = NULL;
			foreach ($links as $link) {
				if (preg_match('/<(.*?)>; rel="next"$/', $link, $matches)) {
					$nextpage = $matches[1];
					// echo 'DEBUGGING INFO<br /><br />';
					// util_prePrintR($nextpage);
				}
			}
			// this loop will break when no more paged sets of data exist
			if (!isset($nextpage)) {
				// close curl resource to free up system resources
				// curl_close($ch); // PHP 8.5: curl_close() is a deprecated no-op
				break;
			}

			curl_setopt($ch, CURLOPT_URL, $nextpage);
			$curl_results = curl_exec($ch);

			if ($curl_results !== FALSE) {
				$header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
				$header      = substr($curl_results, 0, $header_size);
				$body        .= substr($curl_results, $header_size);
			}
		}
		if (preg_match('/\]\[/', $body)) {
			$body = preg_replace('/\]\[/', ',', $body);
		}

		// echo 'DEBUGGING INFO<br /><br />';
		// echo 'DEBUGGING INFO<br /><br />';echo '$header_size = ' . $header_size . "<br /><br />";
		// echo 'DEBUGGING INFO<br /><br />';		echo '$header = ' . $header . "<br /><br />";
		// echo 'DEBUGGING INFO<br /><br />';echo '$body = ' . $body . "<br /><br />";
		// echo 'DEBUGGING INFO<br /><br />';echo 'path = ' . LTI_TOOL_CONSUMER_URL . $apiPathPrefix . $courseID . $apiPathEndpoint . $nextpage . "<br /><br />";
		// echo 'DEBUGGING INFO<br /><br />';echo '$header_size = ' . $header_size . "<br /><br />";
		// echo 'DEBUGGING INFO<br /><br />';echo '$header = ' . $header . "<br /><br />";
		// echo 'DEBUGGING INFO<br /><br />';echo '$body = ' . $body . "<br /><br />";

		// convert the returned json data to array
		$tmp_output = json_decode($body, TRUE);

		// push new array items onto array container
		foreach ($tmp_output as $obj) {
			array_push($data_all, $obj); // same as: $data_all[] = $obj;
		}

		// trim out cruft: remove incomplete enrollments
		foreach ($data_all as $i => $row) {
			if ($row['enrollment_state'] == "invited") {
				// remove 'invited' (i.e. pending) enrollments
				unset($data_all[$i]);
			}
			elseif (isset($row['user']['login_id']) == FALSE) {
				// remove objects for which 'login_id' is null
				unset($data_all[$i]);
			}
		}

		// trim out cruft; save a smaller subset of object indices
		$data_all_trimmed = array_map(function ($elt) {
			// create consistent email address
			if (strchr($elt['user']['login_id'], "@")) {
				// 'login_id' is an already formed email address
				$email = $elt['user']['login_id'];
			}
			else {
				// 'login_id' is a unix short name (use prefix to create email address)
				$email = $elt['user']['login_id'] . '@williams.edu';
			}
			return array(
				'user_id'       => $elt['user']['id'],
				'login_id'      => $elt['user']['login_id'],
				'email'         => $email,
				'type'          => $elt['type'],
				'role'          => $elt['role'],
				'section_id'    => $elt['course_section_id'],
				'full_name'     => $elt['user']['name'],
				'sortable_name' => $elt['user']['sortable_name']
			);
		}, $data_all);

		// merge users who exist in > 1 sections
		$data_all_distinct = [];
		foreach ($data_all_trimmed as $u => $row) {
			if (!array_key_exists($row['user_id'], $data_all_distinct)) {
				$data_all_distinct[$row['user_id']] = $row;
			}
			else {
				// append section_id values such that one user may be in one or more sections
				$data_all_distinct[$row['user_id']]['section_id'] .= "," . $row['section_id'];
			}
		}

		// sort array by last name, A-Z order
		usort($data_all_distinct, function ($a, $b) {
			if ($a['sortable_name'] < $b['sortable_name']) {
				return -1;
			}
			if ($a['sortable_name'] > $b['sortable_name']) {
				return 1;
			}
			return 0;
		});

		// util_prePrintR($data_all_distinct); // debugging

		// return json object
		echo json_encode($data_all_distinct);
	}