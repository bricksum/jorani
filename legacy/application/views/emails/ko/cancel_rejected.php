<?php
/**
 * Email template.You can change the content of this template
 * 
 * @license    http://opensource.org/licenses/MIT MIT
 * @link       https://github.com/jorani/jorani
 * @since      0.6.1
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
    {Lastname} {Firstname} 님, <br />
    <br />
    <p>안타깝게도 취소 요청이 승인되지 않았습니다. 휴가 신청은 원래 상태인 승인됨으로 되돌아갔습니다.</p>
    <p>자세한 내용은 매니저에게 문의하시기 바랍니다. </p>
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
            <td>사유 &nbsp;</td>
            <td>{Cause}</td>
        </tr>
        <tr>
            <td>최근 의견 &nbsp;</td>
            <td>{Comments}</td>
        </tr>
    </table>
    <hr>
    <h5>*** 본 메일은 자동으로 발송된 메시지이므로 회신하지 마시기 바랍니다 ***</h5>
</body>

</html>