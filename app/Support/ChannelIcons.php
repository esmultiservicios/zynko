<?php
 declare(strict_types=1);

function channelMeta(string $type):array{return match($type){'whatsapp'=>['fa-brands fa-whatsapp','WhatsApp'],'messenger'=>['fa-brands fa-facebook-messenger','Messenger'],'instagram'=>['fa-brands fa-instagram','Instagram'],'webchat'=>['fa-solid fa-message','NIVO Web Chat'],'threads'=>['fa-brands fa-threads','Threads'],'thread'=>['fa-brands fa-threads','Threads'],'telegram'=>['fa-brands fa-telegram','Telegram'],'x'=>['fa-brands fa-x-twitter','X / Twitter'],'twitter'=>['fa-brands fa-x-twitter','X / Twitter'],'email'=>['fa-solid fa-envelope','Correo'],default=>['fa-solid fa-comments',ucfirst($type)]};}
