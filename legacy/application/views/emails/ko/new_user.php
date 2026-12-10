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
    {Lastname} {Firstname} 님, Jorani에 오신 것을 환영합니다. 아래 계정 정보로 <a href="{BaseURL}">시스템에 로그인</a>하시기 바랍니다.
    <table border="0">
        <tr>
            <td>아이디</td>
            <td>{Login}</td>
        </tr>
        <tr>
            <?php if ($this->config->item('ldap_enabled') == FALSE) { ?>
                <td>비밀번호</td>
                <td>{Password}</td>
            <?php } else { ?>
                <td>비밀번호</td>
                <td><i>운영 체제(Windows, Linux 등)에 로그인할 때 사용하는 비밀번호입니다.</i>
                </td>
            <?php } ?>
        </tr>
    </table>
    <?php if ($this->config->item('ldap_enabled') == FALSE) { ?>
        로그인한 후에는 <a href="https://jorani.org/how-to-change-my-password.html" title="문서 링크" target="_blank">이 문서</a>의 안내에 따라 비밀번호를 변경할 수 있습니다.
    <?php } ?>
    <hr>
    <h5>*** 본 메일은 자동으로 발송된 메시지이므로 회신하지 마시기 바랍니다 ***</h5>
</body>

</html>