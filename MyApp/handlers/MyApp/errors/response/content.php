<?php

function MyApp_errors_response_content($params)
{
	Q_Response::errorHeaderCode();
	$result = '';
	foreach (Q_Response::getErrors() as $e) {
		$result .= '<p class="MyApp_error">'
			. Q_Html::text($e->getMessage()) . '</p>';
	}
	return $result ? $result : 'An error occurred.';
}
