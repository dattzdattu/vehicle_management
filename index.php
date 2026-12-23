<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Vaahan</title>
<script src="frontend/assets/js/auth.js" data-base="" data-public="1"></script>
</head>
<body>
<script>
(function () {
  var user = VaahanAuth.getUser();
  var token = VaahanAuth.getToken();
  if (!token || !user) {
    location.href = 'login.php';
  } else {
    location.href = VaahanAuth.getHomeUrl(user);
  }
})();
</script>
</body>
</html>

