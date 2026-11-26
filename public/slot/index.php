<?
require_once __DIR__ . '/../../../bootstrap.php';
require_once CLASS_PATH . 'Auth/Auth.php';

$isLogged = Auth::requireUserObject('obj_user');

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sala</title>
</head>
<body>
    <section>
        <div>
            <h1>NOME DA SALA</h1>
            <h2>Nome institucional</h2>
        </div>
        <div>
            <img src="" alt="">
            <p>descrição</p>
        </div>
        <div>
            posicao no mapa do svg
        </div>
    </section>
    <!-- usar $isLogged pra verificar se o user ta logado seguindo os principios do solid-->
</body>
</html>