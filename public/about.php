<?php

require dirname(__DIR__).'/vendor/autoload.php';

FrogFind\Html::headers();
?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 2.0//EN">
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">

<html>
<head>
	<title>FrogFind!</title>
</head>
<body>

    <form action="/" method="get">  
    <a href="/"><font size=6 color="#008000">Frog</font><font size=6 color="#000000">Find!</font></a> Leap again: <input type="text" size="30" name="q" value="">
    <input type="submit" value="Ribbbit!">
    </form>
    <hr>
    <br>
    <center>
    <h1>What in the world is FrogFind?</h1>
    <small>A quick FAQ on an unconventional search engine</small>
    </center>
    <br>
    <h3>Who made FrogFind?</h3>
    FrogFind was originally created by Sean, A.K.A. <a href="https://youtube.com/ActionRetro">Action Retro</a> on YouTube, to help 80's and 90's Macs and other vintage computers get online. Modern websites often rely on JavaScript, CSS, and encryption that these machines cannot handle, so FrogFind makes the web available as basic HTML. This fork is maintained by <a href="https://github.com/MichaelTrip/FrogFind">MichaelTrip</a>.
    <h3>How does FrogFind work?</h3>
    FrogFind converts DuckDuckGo and SearXNG search results to extremely basic HTML that old browsers can read. When clicking through to pages from search results, those pages are processed through a <a href="https://github.com/fivefilters/readability.php" target="_blank">PHP port of Mozilla's Readability</a>, which is what powers Firefox's reader mode. FrogFind further strips down the results to be as basic HTML as possible. 
    <h3>What machines do you test FrogFind on?</h3>
    The original FrogFind was designed with classic Macs in mind and tested by Action Retro on an SE/30 in 1 bit color at 512x384 resolution, using Netscape 1.1N and 2.0.2 and 68k Mac versions of iCab. FrogFind should also work great on any text-based web browser!
    <h3>How can I report a problem or suggest an improvement?</h3>
    Please open an issue on <a href="https://github.com/MichaelTrip/FrogFind/issues">GitHub Issues</a> for this fork.
<?php FrogFind\Html::footer(); ?>
</body>
</html>