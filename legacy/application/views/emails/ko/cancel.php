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
    <p>{Lastname} {Firstname} 님이 신청한 휴가의 취소를 요청했습니다. 아래 <a href="{BaseUrl}leaves/{LeaveId}">상세 내용</a>을 확인하시기 바랍니다.</p>
    <table border="0">
        <tr>
            <td>시작 &nbsp;</td>
            <td>{StartDate}&nbsp;({StartDateType})</td>
        </tr>
        <tr>
            <td>종료 &nbsp;</td>
            <td>{EndDate}&nbsp;({EndDateType})</td>
        </tr>
        <tr>
            <td>유형 &nbsp;</td>
            <td>{Type}</td>
        </tr>
        <tr>
            <td>기간 &nbsp;</td>
            <td>{Duration}</td>
        </tr>
        <tr>
            <td>잔여 일수 &nbsp;</td>
            <td>{Balance}</td>
        </tr>
        <tr>
            <td>사유 &nbsp;</td>
            <td>{Reason}</td>
        </tr>
        <tr>
            <td>최근 의견 &nbsp;</td>
            <td>{Comments}</td>
        </tr>
        <tr>
            <td><a href="{BaseUrl}requests/cancellation/accept/{LeaveId}">취소 승인</a> &nbsp;</td>
            <td><a href="{BaseUrl}requests?cancel_rejected={LeaveId}">취소 반려</a></td>
        </tr>
    </table>
    <br />
    <hr>
    <h5>*** 본 메일은 자동으로 발송된 메시지이므로 회신하지 마시기 바랍니다 ***</h5>
</body>

</html>