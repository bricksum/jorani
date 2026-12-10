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
    {Lastname} {Firstname} 님, <br />
    <br />
    안타깝게도 신청하신 초과 근무가 반려되었습니다. 자세한 내용은 매니저에게 문의하시기 바랍니다.<br />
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
    <hr>
    <h5>*** 본 메일은 자동으로 발송된 메시지이므로 회신하지 마시기 바랍니다 ***</h5>
</body>

</html>