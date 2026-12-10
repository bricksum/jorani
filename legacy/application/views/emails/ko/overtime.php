<?php
/**
 * Email template.You can change the content of this template
 * 
 * @license https://opensource.org/licenses/MIT MIT
 * @link https://github.com/jorani/jorani
 * @since         0.1.0
 */
?>
<html lang="ko">

<head>
    <meta content="text/html; charset=utf-8" http-equiv="Content-Type">
    <meta charset="UTF-8">
    <style>
        table {
            width: 50%;
            margin: 5px;
            border-collapse: collapse;
        }

        table,
        th,
        td {
            border: 1px solid black;
        }

        th,
        td {
            padding: 20px;
        }

        h5 {
            color: red;
        }
    </style>
</head>

<body>
    <h3>{Title}</h3>
    {Lastname} {Firstname} 님이 초과 근무를 신청했습니다. 아래 상세 내용을 확인하시기 바랍니다.<br />
    <table border="0">
        <tr>
            <td>날짜 &nbsp;</td>
            <td>{Date}</td>
        </tr>
        <tr>
            <td>기간 &nbsp;</td>
            <td>{Duration}</td>
        </tr>
        <tr>
            <td>사유 &nbsp;</td>
            <td>{Cause}</td>
        </tr>
    </table>
    <a href="{UrlAccept}">승인</a>
    <a href="{UrlReject}">반려</a>
    <hr>
    <h5>*** 본 메일은 자동으로 발송된 메시지이므로 회신하지 마시기 바랍니다 ***</h5>
</body>

</html>