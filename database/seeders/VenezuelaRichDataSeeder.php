<?php

namespace App\Database\Seeders;

use PDO;

/**
 * Seeder integral de datos realistas de Venezuela (Barquisimeto / Edo. Lara)
 * para poblar estadísticas, gráficos, KPIs y reportes PDF de SICGOV.
 */
class VenezuelaRichDataSeeder
{
    private PDO $biz;
    private PDO $sec;

    public function __construct(PDO $biz, PDO $sec)
    {
        $this->biz = $biz;
        $this->sec = $sec;
        $this->biz->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->sec->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        mt_srand(20261127);
    }

    public function run(): array
    {
        $summary = [];

        $this->limpiarRuidoDePruebas();
        $personas = $this->seedPersonas();
        $summary['personas_agregadas'] = count($personas['nuevas']);

        $clientes = $this->seedClientes($personas['clientes_pool']);
        $summary['clientes_activos_totales'] = count($clientes);

        $empleados = $this->seedEmpleados($personas['empleados_pool']);
        $summary['empleados_activos_totales'] = count($empleados);

        $usuarios = $this->seedUsuarios($empleados);
        $summary['usuarios_totales'] = count($usuarios);

        $mesas = $this->seedAreasYMesas();
        $summary['mesas_activas_totales'] = count($mesas);

        $productos = $this->seedProductosYCategorias();
        $summary['productos_activos_totales'] = count($productos);

        $insumosResumen = $this->seedProveedoresInsumosYMovimientos();
        $summary['proveedores_totales'] = $insumosResumen['proveedores'];
        $summary['insumos_totales'] = $insumosResumen['insumos'];
        $summary['movimientos_insumo_agregados'] = $insumosResumen['movimientos'];

        $pedidosResumen = $this->seedPedidosYDetalleYPagos($clientes, $empleados, $mesas, $productos);
        $summary['pedidos_agregados'] = $pedidosResumen['pedidos'];
        $summary['detalles_agregados'] = $pedidosResumen['detalles'];
        $summary['pagos_agregados'] = $pedidosResumen['pagos'];

        $reservasResumen = $this->seedReservaciones($clientes, $mesas);
        $summary['reservaciones_agregadas'] = $reservasResumen['reservaciones'];

        $rrhhResumen = $this->seedAsistenciasTurnosYPermisos($empleados);
        $summary['asistencias_agregadas'] = $rrhhResumen['asistencias'];
        $summary['permisos_agregados'] = $rrhhResumen['permisos'];

        $extraResumen = $this->seedPromocionesNoticiasYBitacora($productos, $usuarios);
        $summary['promociones_agregadas'] = $extraResumen['promociones'];
        $summary['noticias_agregadas'] = $extraResumen['noticias'];
        $summary['bitacora_agregada'] = $extraResumen['bitacora'];

        return $summary;
    }

    private function limpiarRuidoDePruebas(): void
    {
        // Desactivar registros basura de pruebas API/Postman para reportes limpios
        $this->biz->exec("UPDATE cargo SET estatus = 0 WHERE nombre_cargo LIKE '%Negativo%' OR nombre_cargo LIKE '%API Test%' OR id_cargo LIKE 'CARG0%' OR id_cargo LIKE 'CARG1%' OR id_cargo LIKE 'CARG2%' OR id_cargo LIKE 'CARG3%' OR id_cargo LIKE 'CARG4%' OR id_cargo LIKE 'CARG8%'");
        $this->biz->exec("UPDATE area_mesa SET estatus = 0 WHERE nombre = 'Terraza Lounge Exterior'");
        $this->biz->exec("UPDATE tipo_permiso SET estatus = 0 WHERE id_tipo_permiso IN ('INGR2408202611242028222408','INGR3648202611242027133648','INGR4643202611151126044643','INGR9726202611211950399726')");
        $this->sec->exec("UPDATE rol SET estatus = 0 WHERE nombre_rol LIKE '%Hacker%' OR nombre_rol LIKE '%Inyectado%'");

        // Renombrar turno genérico y productos Faker latinos preservando FKs
        $this->biz->exec("UPDATE turno SET nombre = 'Turno Matutino', hora_inicio = '08:00:00', hora_fin = '16:00:00' WHERE id_turno = 'TUR1381202609171130311381'");
        $this->biz->exec("UPDATE producto SET nombre_producto = 'Tequeños Artesanales (8 uds)', descripcion = 'Crujientes tequeños rellenos de queso blanco llanero con salsa tártara', precio = 6.50, tipo_producto = 'COCINA' WHERE id_producto = 'PROD-000320260611' AND nombre_producto = 'Occaecati nihil'");
        $this->biz->exec("UPDATE producto SET nombre_producto = 'Tostones Playeros Mixtos', descripcion = 'Plátano verde crujiente con queso rallado, ensalada rayada y carne mechada', precio = 8.50, tipo_producto = 'COCINA' WHERE id_producto = 'PROD-000720260611' AND nombre_producto = 'Commodi at'");

        // Normalizar personas de prueba antiguas a nombres/direcciones venezolanas realistas
        $fixes = [
            ['V-000000000', 'Ricardo', 'Mendoza', '0414-5128890', 'rmendoza.bqto@gmail.com', 'Urb. Nueva Segovia, Calle 4 con Carrera 2, Barquisimeto, Edo. Lara'],
            ['V-28111222', 'Valeria', 'Colmenares', '0424-5401122', 'valeria.colmenares@gmail.com', 'Av. Lara con Calle 8, Res. El Parque, Barquisimeto, Edo. Lara'],
            ['V-29999888', 'Alejandro', 'Briceño', '0412-5189933', 'alejandro.briceno@gmail.com', 'Av. Intercomunal Cabudare, Urb. La Mata, Edo. Lara'],
            ['E-436588555', 'Mariana', 'Villasmil', '0416-6517740', 'mariana.villasmil@gmail.com', 'Urb. Tierra Negra, Calle 72, Maracaibo, Edo. Zulia'],
            ['V-11603703', 'Martín', 'Burgos', '0414-5214490', 'martin.burgos.lara@gmail.com', 'Av. 20 entre Calles 31 y 32, Centro, Barquisimeto, Edo. Lara'],
            ['V-16922393', 'Enmanuel', 'Balderas', '0412-6743210', 'enmanuel.balderas@gmail.com', 'Urb. El Pedregal, Carrera 5, Barquisimeto, Edo. Lara'],
            ['V-21017978', 'Raúl', 'Contreras', '0424-5098871', 'raul.contreras.ve@gmail.com', 'Av. Las Industrias, Urb. Obelisco, Barquisimeto, Edo. Lara'],
            ['V-22284399', 'Mario', 'Ulloa', '0416-7821104', 'mario.ulloa.bqto@gmail.com', 'Urb. Santa Elena, Calle 3, Barquisimeto, Edo. Lara'],
            ['V-27095670', 'Alejandra', 'Grijalva', '0414-6099650', 'alejandra.grijalva@gmail.com', 'Urb. El Recreo, Cabudare, Edo. Lara'],
            ['V-27944092', 'Érika', 'Cruz', '0412-4141086', 'erika.cruz.ve@gmail.com', 'Av. Los Leones, Torre Empresarial, Barquisimeto, Edo. Lara'],
            ['V-32858359', 'Gabriela', 'Rentería', '0424-1978848', 'gabriela.renteria@gmail.com', 'Urb. Patarata, Calle 2, Barquisimeto, Edo. Lara'],
            ['V-33920706', 'Alexis', 'Navarro', '0414-6771071', 'alexis.navarro@gmail.com', 'Av. Florencio Jiménez, Quíbor, Edo. Lara'],
            ['V-34233516', 'Carla', 'Melgar', '0412-5383337', 'carla.melgar@gmail.com', 'Urb. El Trigal Norte, Valencia, Edo. Carabobo'],
            ['V-52088190', 'Gonzalo', 'Sauceda', '0414-5059482', 'gonzalo.sauceda@gmail.com', 'Av. Venezuela con Calle 29, Barquisimeto, Edo. Lara'],
            ['V-64132633', 'Ariadna', 'Garza', '0424-7452319', 'ariadna.garza@gmail.com', 'Urb. Chacao, Av. Francisco de Miranda, Caracas, Distrito Capital'],
            ['V-68183467', 'Hugo', 'Matos', '0416-9671399', 'hugo.matos.ve@gmail.com', 'Urb. Fundalara, Vereda 8, Barquisimeto, Edo. Lara'],
            ['V-70444533', 'Darío', 'Chacón', '0414-7494826', 'dario.chacon@gmail.com', 'Urb. Valle Hondo, Cabudare, Edo. Lara'],
            ['V-91174347', 'Elena', 'Tijerina', '0412-5517957', 'elena.tijerina@gmail.com', 'Av. Bolívar Norte, Valencia, Edo. Carabobo'],
            ['V-92108587', 'Blanca', 'Vásquez', '0424-4551762', 'blanca.vasquez@gmail.com', 'Urb. El Parral, Barquisimeto, Edo. Lara'],
            ['V-92187658', 'Santiago', 'Cortés', '0414-6859389', 'santiago.cortes@gmail.com', 'Carrera 19 con Calle 14, Barquisimeto, Edo. Lara'],
            ['V-96679533', 'Samuel', 'Roca', '0426-9518855', 'samuel.roca@gmail.com', 'Urb. Los Cardones, Barquisimeto, Edo. Lara'],
        ];
        $stmFix = $this->biz->prepare("UPDATE persona SET nombre = ?, apellido = ?, telefono = ?, correo = ?, direccion = ? WHERE cedula = ?");
        foreach ($fixes as $f) {
            try {
                $stmFix->execute([$f[1], $f[2], $f[3], $f[4], $f[5], $f[0]]);
            } catch (\Throwable $e) {
                // Ignorar si correo colisiona
            }
        }
    }

    private function seedPersonas(): array
    {
        $catalogo = [
            // Empleados adicionales (12)
            ['V-18452310', 'Carlos', 'Pérez', '1988-03-14', '0414-5123401', 'carlos.perez.gv@gmail.com', 'Urb. Bararida, Vereda 12, Barquisimeto, Edo. Lara', 'M', 'emp'],
            ['V-19384712', 'María', 'Rodríguez', '1990-07-22', '0424-5589012', 'maria.rodriguez.gv@gmail.com', 'Av. Moran con Carrera 23, Barquisimeto, Edo. Lara', 'F', 'emp'],
            ['V-20841920', 'Luis', 'González', '1992-11-05', '0412-5334109', 'luis.gonzalez.gv@gmail.com', 'Urb. Las Mercedes, Cabudare, Edo. Lara', 'M', 'emp'],
            ['V-22671834', 'Yelitza', 'Márquez', '1994-05-19', '0416-5402291', 'yelitza.marquez.gv@gmail.com', 'Sector Santa Rosa, Barquisimeto, Edo. Lara', 'F', 'emp'],
            ['V-24109382', 'José Gregorio', 'Silva', '1995-09-30', '0414-5897732', 'jose.silva.gv@gmail.com', 'Urb. El Ujano, Calle 4, Barquisimeto, Edo. Lara', 'M', 'emp'],
            ['V-25901234', 'Andreína', 'Quintero', '1997-01-12', '0424-5126678', 'andreina.quintero.gv@gmail.com', 'Av. Libertador, Barquisimeto, Edo. Lara', 'F', 'emp'],
            ['V-26783411', 'Jesús', 'Linares', '1998-06-25', '0412-5678910', 'jesus.linares.gv@gmail.com', 'Urb. Tarabana II, Cabudare, Edo. Lara', 'M', 'emp'],
            ['V-27451983', 'Oriana', 'Castillo', '1999-10-08', '0414-5019283', 'oriana.castillo.gv@gmail.com', 'Urb. Del Este, Carrera 1, Barquisimeto, Edo. Lara', 'F', 'emp'],
            ['V-28391044', 'Rafael', 'Escalona', '2000-02-17', '0424-5910234', 'rafael.escalona.gv@gmail.com', 'Sector La Carucieña, Barquisimeto, Edo. Lara', 'M', 'emp'],
            ['V-29481022', 'Daniela', 'Camacho', '2001-08-29', '0412-5987654', 'daniela.camacho.gv@gmail.com', 'Urb. Los Pinos, Cabudare, Edo. Lara', 'F', 'emp'],
            ['V-23491827', 'Wilmer', 'Mendoza', '1993-12-03', '0416-5112345', 'wilmer.mendoza.gv@gmail.com', 'Av. Florencio Jiménez Km 4, Barquisimeto, Edo. Lara', 'M', 'emp'],
            ['V-26190482', 'Katherin', 'Alvarado', '1997-04-11', '0414-5773219', 'katherin.alvarado.gv@gmail.com', 'Urb. La Rosaleda, Barquisimeto, Edo. Lara', 'F', 'emp'],

            // Clientes frecuentes y variados de toda Venezuela (36)
            ['V-12904811', 'Antonio', 'Bautista', '1978-05-10', '0414-5102938', 'antonio.bautista@gmail.com', 'Urb. Nueva Segovia, Calle 6, Barquisimeto, Edo. Lara', 'M', 'cli'],
            ['V-13847291', 'Carolina', 'Sánchez', '1980-08-15', '0424-5239841', 'carolina.sanchez.lara@gmail.com', 'Av. Lara, Torre Europa, Barquisimeto, Edo. Lara', 'F', 'cli'],
            ['V-14920184', 'Fernando', 'Giménez', '1982-01-24', '0412-5448120', 'fernando.gimenez@hotmail.com', 'Urb. El Este, Carrera 3, Barquisimeto, Edo. Lara', 'M', 'cli'],
            ['V-15239012', 'Patricia', 'Pacheco', '1983-11-18', '0414-5672310', 'patricia.pacheco@gmail.com', 'Urb. Los Samanes, Maracay, Edo. Aragua', 'F', 'cli'],
            ['V-16482910', 'Ricardo', 'Hernández', '1985-03-07', '0416-5891204', 'ricardo.hdz.bqto@gmail.com', 'Av. Pedro León Torres, Barquisimeto, Edo. Lara', 'M', 'cli'],
            ['V-17392018', 'Mónica', 'Aranguren', '1986-09-12', '0424-5901122', 'monica.aranguren@outlook.com', 'Urb. La Trigaleña, Valencia, Edo. Carabobo', 'F', 'cli'],
            ['V-18203948', 'Eduardo', 'Urdaneta', '1987-04-28', '0412-6702211', 'eduardo.urdaneta@gmail.com', 'Av. Bella Vista, Maracaibo, Edo. Zulia', 'M', 'cli'],
            ['V-19102938', 'Yennifer', 'Rojas', '1989-12-09', '0414-5304455', 'yennifer.rojas@gmail.com', 'Urb. La Hacienda, Cabudare, Edo. Lara', 'F', 'cli'],
            ['V-19847210', 'Miguel Ángel', 'Parra', '1990-06-14', '0424-5119988', 'miguel.parra.ve@gmail.com', 'Av. Venezuela con Calle 22, Barquisimeto, Edo. Lara', 'M', 'cli'],
            ['V-20192837', 'Sofía', 'Lozada', '1991-02-20', '0412-5023344', 'sofia.lozada@gmail.com', 'Urb. Alto Prado, Baruta, Caracas', 'F', 'cli'],
            ['V-20984712', 'Javier', 'Peña', '1992-07-03', '0414-5489011', 'javier.pena.lara@gmail.com', 'Sector Centro, Quíbor, Edo. Lara', 'M', 'cli'],
            ['V-21394810', 'Norelys', 'Sequera', '1993-10-16', '0416-5732198', 'norelys.sequera@gmail.com', 'Av. Fraternidad, El Tocuyo, Edo. Lara', 'F', 'cli'],
            ['V-21894012', 'Gustavo', 'Alvarado', '1994-01-29', '0424-5210099', 'gustavo.alvarado@gmail.com', 'Urb. Las Trinitarias, Barquisimeto, Edo. Lara', 'M', 'cli'],
            ['V-22481920', 'Stephanie', 'Borges', '1994-08-05', '0412-5791133', 'stephanie.borges@gmail.com', 'Urb. El Golf, Cabudare, Edo. Lara', 'F', 'cli'],
            ['V-23192837', 'Andrés', 'Torrealba', '1995-04-14', '0414-5558899', 'andres.torrealba.ve@gmail.com', 'Urb. Terepaima, Cabudare, Edo. Lara', 'M', 'cli'],
            ['V-23948120', 'Verónica', 'Chirinos', '1996-11-22', '0424-5637712', 'veronica.chirinos@gmail.com', 'Av. Argimiro Gabaldón, Lechería, Edo. Anzoátegui', 'F', 'cli'],
            ['V-24391820', 'Diego', 'Orellana', '1996-05-08', '0412-5284477', 'diego.orellana@gmail.com', 'Urb. Los Sauces, Barquisimeto, Edo. Lara', 'M', 'cli'],
            ['V-24819203', 'Camila', 'Márquez', '1997-09-19', '0414-5928374', 'camila.marquez@gmail.com', 'Av. Las Américas, Mérida, Edo. Mérida', 'F', 'cli'],
            ['V-25102938', 'Sebastián', 'Rivas', '1998-03-27', '0424-5049182', 'sebastian.rivas@gmail.com', 'Urb. El Recreo, Barquisimeto, Edo. Lara', 'M', 'cli'],
            ['V-25738291', 'Paola', 'Núñez', '1998-12-01', '0412-5401928', 'paola.nunez@gmail.com', 'Carrera 17 con Calle 20, Barquisimeto, Edo. Lara', 'F', 'cli'],
            ['V-26391029', 'Mateo', 'Cárdenas', '1999-07-11', '0414-5810293', 'mateo.cardenas@gmail.com', 'Urb. El Obelisco, Barquisimeto, Edo. Lara', 'M', 'cli'],
            ['V-26948102', 'Isabella', 'Salazar', '2000-02-04', '0424-5339911', 'isabella.salazar@gmail.com', 'Urb. Altamira, Chacao, Caracas', 'F', 'cli'],
            ['V-27391820', 'Cristian', 'Mujica', '2000-08-23', '0416-5482210', 'cristian.mujica@gmail.com', 'Av. Circunvalación Norte, Barquisimeto, Edo. Lara', 'M', 'cli'],
            ['V-27910293', 'Valentina', 'Gil', '2001-04-30', '0412-5190283', 'valentina.gil.ve@gmail.com', 'Urb. Tierra del Sol, Cabudare, Edo. Lara', 'F', 'cli'],
            ['V-28491028', 'Gabriel', 'Sivira', '2001-10-15', '0414-5627381', 'gabriel.sivira@gmail.com', 'Sector Zona Centro, Carora, Edo. Lara', 'M', 'cli'],
            ['V-28910294', 'Lucía', 'Yépez', '2002-01-19', '0424-5719283', 'lucia.yepez@gmail.com', 'Urb. Patarata, Barquisimeto, Edo. Lara', 'F', 'cli'],
            ['V-29384710', 'Samuel', 'Bastidas', '2002-06-07', '0412-5839201', 'samuel.bastidas@gmail.com', 'Urb. Piedra Azul, Baruta, Caracas', 'M', 'cli'],
            ['V-29847102', 'Mariangel', 'Pineda', '2003-03-14', '0414-5092831', 'mariangel.pineda@gmail.com', 'Urb. Las Acacias, Barquisimeto, Edo. Lara', 'F', 'cli'],
            ['V-30192834', 'Esteban', 'Lucena', '2003-09-25', '0424-5948201', 'esteban.lucena@gmail.com', 'Av. Bolívar, Yaritagua, Edo. Yaracuy', 'M', 'cli'],
            ['V-30647182', 'Antonella', 'Freitez', '2004-05-02', '0412-5371829', 'antonella.freitez@gmail.com', 'Urb. Valle Hondo, Cabudare, Edo. Lara', 'F', 'cli'],
            ['V-11492038', 'Beatriz', 'Gómez', '1976-11-21', '0414-5218394', 'beatriz.gomez.ve@gmail.com', 'Urb. El Parral, Barquisimeto, Edo. Lara', 'F', 'cli'],
            ['V-14203912', 'Humberto', 'Aular', '1981-02-13', '0426-5489201', 'humberto.aular@gmail.com', 'Urb. Los Libertadores, Barquisimeto, Edo. Lara', 'M', 'cli'],
            ['E-81920384', 'Nicolás', 'Fernández', '1984-07-29', '0414-5918273', 'nicolas.fernandez.ve@gmail.com', 'Urb. Club Hípico Las Trinitarias, Barquisimeto, Edo. Lara', 'M', 'cli'],
            ['E-82491023', 'Claudia', 'Restrepo', '1989-10-04', '0424-5402918', 'claudia.restrepo.ve@gmail.com', 'Av. Lara, Res. El Mirador, Barquisimeto, Edo. Lara', 'F', 'cli'],
            ['V-17920381', 'Óscar', 'Gutiérrez', '1987-01-17', '0412-5109284', 'oscar.gutierrez.ve@gmail.com', 'Av. Fuerzas Armadas, Maracaibo, Edo. Zulia', 'M', 'cli'],
            ['V-22819204', 'Fabiana', 'Peraza', '1995-08-26', '0414-5728391', 'fabiana.peraza@gmail.com', 'Urb. La Mora, Cabudare, Edo. Lara', 'F', 'cli'],
        ];

        $sql = "INSERT IGNORE INTO persona (cedula, documento, nombre, apellido, fecha_nacimiento, telefono, correo, direccion, sexo)
                VALUES (:ced, NULL, :nom, :ape, :fnac, :tel, :cor, :dir, :sex)";
        $stm = $this->biz->prepare($sql);

        $nuevas = [];
        $empPool = [];
        $cliPool = [];

        foreach ($catalogo as $p) {
            $stm->execute([
                ':ced' => $p[0],
                ':nom' => $p[1],
                ':ape' => $p[2],
                ':fnac' => $p[3],
                ':tel' => $p[4],
                ':cor' => $p[5],
                ':dir' => $p[6],
                ':sex' => $p[7],
            ]);
            if ($stm->rowCount() > 0) {
                $nuevas[] = $p[0];
            }
            if ($p[8] === 'emp') {
                $empPool[] = $p;
            } else {
                $cliPool[] = $p;
            }
        }

        return ['nuevas' => $nuevas, 'empleados_pool' => $empPool, 'clientes_pool' => $cliPool];
    }

    private function seedClientes(array $cliPool): array
    {
        $sql = "INSERT IGNORE INTO cliente (cedula, fecha_registro, estatus) VALUES (:ced, :freg, 1)";
        $stm = $this->biz->prepare($sql);

        foreach ($cliPool as $idx => $p) {
            $daysAgo = ($idx * 17) % 340;
            $hr = str_pad((string)(9 + ($idx % 12)), 2, '0', STR_PAD_LEFT);
            $mn = str_pad((string)(($idx * 7) % 60), 2, '0', STR_PAD_LEFT);
            $ts = date('Y-m-d', strtotime("-{$daysAgo} days")) . " {$hr}:{$mn}:00";
            $stm->execute([':ced' => $p[0], ':freg' => $ts]);
        }

        return $this->biz->query("SELECT cedula FROM cliente WHERE estatus = 1")->fetchAll(PDO::FETCH_COLUMN);
    }

    private function seedEmpleados(array $empPool): array
    {
        // Cargos venezolanos reales adicionales
        $extraCargos = [
            ['CARGOVE01', 'Chef Ejecutivo'],
            ['CARGOVE02', 'Hostess'],
            ['CARGOVE03', 'Parrillero'],
            ['CARGOVE04', 'Repartidor Delivery'],
        ];
        $stmC = $this->biz->prepare("INSERT IGNORE INTO cargo (id_cargo, nombre_cargo, estatus) VALUES (?, ?, 1)");
        foreach ($extraCargos as $c) {
            $stmC->execute($c);
        }

        $cargosAsignables = [
            'CARGO00120260519200547232', // Mesero
            'CARGO00220260519200547232', // Cocinero
            'CARGO00320260519200547232', // Cajero
            'CARGO00420260519200547232', // Bartender
            'CARGO00620260519200547232', // Supervisor
            'CARGOVE01',
            'CARGOVE02',
            'CARGOVE03',
            'CARGOVE04',
        ];

        $sql = "INSERT IGNORE INTO empleado (cedula, id_cargo, fecha_ingreso, estatus) VALUES (:ced, :cargo, :fing, 1)";
        $stm = $this->biz->prepare($sql);

        foreach ($empPool as $i => $p) {
            $cargo = $cargosAsignables[$i % count($cargosAsignables)];
            $monthsAgo = 2 + ($i * 2);
            $fing = date('Y-m-d', strtotime("-{$monthsAgo} months"));
            $stm->execute([':ced' => $p[0], ':cargo' => $cargo, ':fing' => $fing]);
        }

        return $this->biz->query("SELECT cedula FROM empleado WHERE estatus = 1")->fetchAll(PDO::FETCH_ASSOC);
    }

    private function seedUsuarios(array $empleados): array
    {
        // Roles limpios adicionales
        $stmRol = $this->sec->prepare("INSERT IGNORE INTO rol (id_rol, nombre_rol, estatus) VALUES (?, ?, 1)");
        $stmRol->execute(['ROLVE_MESERO', 'Mesero']);
        $stmRol->execute(['ROLVE_SUPERVISOR', 'Supervisor']);

        $staffUsers = [
            ['V-18452310', 'GEREN00520251001', 'cperez', '2026-11-26 19:40:12'],
            ['V-19384712', 'ROLS5171202607091004255171', 'mrodriguez', '2026-11-27 08:15:40'],
            ['V-20841920', 'ROLVE_MESERO', 'lgonzalez', '2026-11-27 09:05:11'],
            ['V-22671834', 'ROLVE_SUPERVISOR', 'ymarquez', '2026-11-26 22:10:05'],
            ['V-24109382', 'ROLVE_MESERO', 'jsilva', '2026-11-25 21:30:44'],
            ['V-25901234', 'ROLS5171202607091004255171', 'aquintero', '2026-11-27 07:55:20'],
            ['V-26783411', 'ROLVE_MESERO', 'jlinares', '2026-11-24 20:14:33'],
            ['V-27451983', 'ADMIN00120251001', 'ocastillo', '2026-11-27 09:12:08'],
            ['V-28391044', 'ROLVE_MESERO', 'rescalona', '2026-11-23 18:45:19'],
            ['V-29481022', 'ROLVE_SUPERVISOR', 'dcamacho', '2026-11-26 15:22:01'],
        ];

        $hash = password_hash('Sicgov2026*', PASSWORD_DEFAULT);
        $sql = "INSERT IGNORE INTO usuario (cedula, id_rol, username, clave, tema, ultimo_acceso, fecha_registro, estatus, estatus_clave)
                VALUES (:ced, :rol, :usr, :clv, 'dark', :ult, '2026-08-01 09:00:00', 1, 1)";
        $stm = $this->sec->prepare($sql);

        foreach ($staffUsers as $u) {
            $stm->execute([
                ':ced' => $u[0],
                ':rol' => $u[1],
                ':usr' => $u[2],
                ':clv' => $hash,
                ':ult' => $u[3],
            ]);
        }

        // Actualizar ultimo_acceso de usuarios base si están NULL para que el reporte de Usuarios se vea completo
        $this->sec->exec("UPDATE usuario SET ultimo_acceso = '2026-11-27 09:15:00' WHERE cedula IN ('V-00000000','V-12345678') AND ultimo_acceso IS NULL");
        $this->sec->exec("UPDATE usuario SET ultimo_acceso = '2026-11-26 17:40:00' WHERE cedula = 'V-12345677' AND ultimo_acceso IS NULL");
        $this->sec->exec("UPDATE usuario SET ultimo_acceso = '2026-11-25 14:20:00' WHERE cedula = 'V-28165452' AND ultimo_acceso IS NULL");

        // Asegurar permisos completos para ADMINISTRADOR y GERENTE si faltan en BD de prueba
        $superPerms = $this->sec->query("SELECT id_modulo, accion FROM permiso WHERE id_rol = 'ROLS71920260602140652719' AND estatus = 1")->fetchAll(PDO::FETCH_ASSOC);
        $stmPerm = $this->sec->prepare("INSERT IGNORE INTO permiso (id_permiso, id_rol, id_modulo, accion, estatus) VALUES (?, ?, ?, ?, 1)");
        foreach (['ADMIN00120251001' => 'ADM', 'GEREN00520251001' => 'GER'] as $rolId => $pfx) {
            foreach ($superPerms as $pi => $sp) {
                $existsP = $this->sec->prepare("SELECT 1 FROM permiso WHERE id_rol = ? AND id_modulo = ? AND accion = ? LIMIT 1");
                $existsP->execute([$rolId, $sp['id_modulo'], $sp['accion']]);
                if (!$existsP->fetchColumn()) {
                    $stmPerm->execute(['PVE_' . $pfx . '_' . str_pad((string)$pi, 4, '0', STR_PAD_LEFT), $rolId, $sp['id_modulo'], $sp['accion']]);
                }
            }
        }

        return $this->sec->query("SELECT cedula, username FROM usuario WHERE estatus = 1")->fetchAll(PDO::FETCH_ASSOC);
    }

    private function seedAreasYMesas(): array
    {
        $this->biz->exec("INSERT IGNORE INTO area_mesa (id_area, nombre, estatus) VALUES ('AREA005VE20261127', 'Patio Colonial', 1)");

        $nuevasMesas = [
            ['MESAVE017', 'AREA005VE20261127', 17, 4, 'OCUPADA'],
            ['MESAVE018', 'AREA005VE20261127', 18, 6, 'DISPONIBLE'],
            ['MESAVE019', 'AREA005VE20261127', 19, 8, 'OCUPADA'],
            ['MESAVE020', 'AREA005VE20261127', 20, 4, 'DISPONIBLE'],
            ['MESAVE021', 'AREA00120260519200547232', 21, 6, 'OCUPADA'],
            ['MESAVE022', 'AREA00220260519200547232', 22, 4, 'DISPONIBLE'],
            ['MESAVE023', 'AREA00320260519200547232', 23, 8, 'OCUPADA'],
            ['MESAVE024', 'AREA00420260519200547232', 24, 2, 'DISPONIBLE'],
        ];
        $stm = $this->biz->prepare("INSERT IGNORE INTO mesa (id_mesa, id_area, numero_mesa, capacidad, estado, estatus) VALUES (?, ?, ?, ?, ?, 1)");
        foreach ($nuevasMesas as $m) {
            $stm->execute($m);
        }

        // Dar variedad real de ocupación actual en salón (~30% ocupadas)
        $this->biz->exec("UPDATE mesa SET estado = 'OCUPADA' WHERE numero_mesa IN (1, 3, 6, 9, 17, 19, 21, 23)");
        $this->biz->exec("UPDATE mesa SET estado = 'MANTENIMIENTO' WHERE numero_mesa = 14");

        return $this->biz->query("SELECT id_mesa, numero_mesa, capacidad FROM mesa WHERE estatus = 1 ORDER BY numero_mesa ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    private function seedProductosYCategorias(): array
    {
        $this->biz->exec("INSERT IGNORE INTO categoria_producto (id_categoria, nombre_categoria, estatus) VALUES ('CATVE_POSTRES_01', 'Postres Criollos', 1)");

        $productos = [
            ['PRODVE001', 'CAT202606111102317495', 'Pabellón Criollo Ejecutivo', 'Carne mechada, caraotas negras, arroz blanco, tajadas y queso rallado', 12.50, 'COCINA'],
            ['PRODVE002', 'CAT202606111102317495', 'Asado Negro Larense', 'Muchacho redondo glaseado en papelón con puré rústico y arroz', 14.00, 'COCINA'],
            ['PRODVE003', 'CAT202606111102317495', 'Churrasco Barquisimetano', '300g de punta trasera a la brasa con yuca frita y guasacaca', 18.00, 'COCINA'],
            ['PRODVE004', 'CAT202606131540568458', 'Cachapa con Queso de Mano', 'Cachapa de maíz tierno artesanal con queso de mano fresco y mantequilla', 8.50, 'COCINA'],
            ['PRODVE005', 'CAT202606131540568458', 'Arepa Reina Pepiada', 'Arepa asada rellena con ensalada de pollo, aguacate y cilantro', 5.50, 'COCINA'],
            ['PRODVE006', 'CAT202606131540568458', 'Arepa La Pelúa', 'Arepa crujiente con carne mechada jugosa y queso amarillo gouda', 6.00, 'COCINA'],
            ['PRODVE007', 'CAT202606131540189625', 'Pepito Larense 3 Carnes', 'Pan campesino con lomito, pollo, chuleta ahumada, tocinetas y salsas', 14.50, 'COCINA'],
            ['PRODVE008', 'CAT202606131540189625', 'Pepito Mixto Good Vibes', 'Carne y pollo a la plancha gratinado con mozzarella y papas fritas', 12.50, 'COCINA'],
            ['PRODVE009', 'CAT202606131540406364', 'Hamburguesa El Obelisco', 'Doble carne artesanal, queso cheddar, tocineta caramelizada en papelón y huevo', 11.00, 'COCINA'],
            ['PRODVE010', 'CAT202606131540406364', 'Hamburguesa Crispy Pollo', 'Pechuga apanada crujiente con ensalada coleslaw y salsa tártara', 9.50, 'COCINA'],
            ['PRODVE011', 'CAT202606131541438741', 'Ración de Tequeños de Guayaba y Queso', '6 tequeños dulces de queso blanco con bocadillo de guayaba', 7.00, 'COCINA'],
            ['PRODVE012', 'CAT202606131541438741', 'Parrillita Tapas para Compartir', 'Chistorra, chorizo de ajo, morcilla, yuca y guasacaca artesanal', 19.50, 'COCINA'],
            ['PRODVE013', 'CATPROD00220260519200547232', 'Empanaditas Criollas (4 uds)', 'Mini empanadas de cazón, pabellón, queso llanero y carne molida', 6.50, 'COCINA'],
            ['PRODVE014', 'CATPROD00520260519200547232', 'Ensalada César con Pollo a la Plancha', 'Lechuga romana fresca, crutones, parmesano y aderezo César', 9.50, 'COCINA'],
            ['PRODVE015', 'CAT202606131542527898', 'Club House Clásico Venezolano', 'Triple piso con pollo, jamón, queso, tocineta, huevo y papas', 10.50, 'COCINA'],
            ['PRODVE016', 'CAT202606131541589223', 'Nuggets de Pollo con Papas', '6 nuggets dorados acompañados de papas a la francesa y jugo natural', 7.50, 'COCINA'],
            ['PRODVE017', 'CAT202611151126186973', 'Mojito de Parchita Fresca', 'Ron blanco venezolano, pulpa natural de parchita, hierbabuena y soda', 6.50, 'BARRA'],
            ['PRODVE018', 'CAT202611151126186973', 'Cocuy Sour Larense', 'Cocuy artesanal de Pecaya, zumo de limón criollo y almíbar de papelón', 7.00, 'BARRA'],
            ['PRODVE019', 'CAT202611151126186973', 'Guarapita Tropical de Mango', 'Cóctel de ron añejo con mango verde, limón y toque picante', 6.00, 'BARRA'],
            ['PRODVE020', 'CAT202611151126186973', 'Tinto de Verano Good Vibes', 'Vino tinto joven, gaseosa de limón y rodajas de naranja', 6.50, 'BARRA'],
            ['PRODVE021', 'CATPROD00320260519200547232', 'Papelón con Limón (Jarra 1L)', 'Bebida tradicional helada de papelón orgánico y limón tahití', 4.50, 'BARRA'],
            ['PRODVE022', 'CATPROD00320260519200547232', 'Chicha Criolla Cremosa', 'Chicha tradicional de arroz con leche condensada y canela', 4.00, 'BARRA'],
            ['PRODVE023', 'CATPROD00320260519200547232', 'Cerveza Polar Pilsen / Solera', 'Bien fría en tercio o botella 222ml', 2.50, 'RETAIL'],
            ['PRODVE024', 'CATPROD00320260519200547232', 'Jugo Natural de Guanábana / Tamarindo', 'Vaso grande preparado al instante', 3.50, 'BARRA'],
            ['PRODVE025', 'CATVE_POSTRES_01', 'Quesillo Tradicional de la Casa', 'Quesillo cremoso acaramelado con toque de ron venezolano', 4.50, 'POSTRE'],
            ['PRODVE026', 'CATVE_POSTRES_01', 'Torta Tres Leches Artesanal', 'Bizcocho húmedo en tres leches coronado con merengue suizo', 5.50, 'POSTRE'],
            ['PRODVE027', 'CATVE_POSTRES_01', 'Bienmesabe de Coco Larense', 'Postre tradicional de crema de coco, bizcocho y canela', 5.50, 'POSTRE'],
        ];

        $sql = "INSERT IGNORE INTO producto (id_producto, id_categoria, nombre_producto, descripcion, precio, imagen, es_personalizable, estatus, tipo_producto, fecha_creacion)
                VALUES (?, ?, ?, ?, ?, 'default-product.png', 1, 1, ?, '2026-07-15 11:00:00')";
        $stm = $this->biz->prepare($sql);
        foreach ($productos as $pr) {
            $stm->execute($pr);
        }

        return $this->biz->query("SELECT id_producto, nombre_producto, precio, tipo_producto FROM producto WHERE estatus = 1")->fetchAll(PDO::FETCH_ASSOC);
    }

    private function seedProveedoresInsumosYMovimientos(): array
    {
        $proveedores = [
            ['J-00006372-9', 'Alimentos Polar Comercial C.A.', '0251-2374411', 'ventas.lara@empresaspolar.com', 'Zona Industrial II, Av. Principal, Barquisimeto, Edo. Lara'],
            ['J-30482910-4', 'Distribuidora Lácteos El Tocuyo C.A.', '0414-5190022', 'pedidos@lacteostocuyo.com.ve', 'Av. Fraternidad, Sector El Molino, El Tocuyo, Edo. Lara'],
            ['J-40192837-1', 'Frigorífico La Llanera de Lara C.A.', '0424-5281144', 'contacto@frigorificollanera.com.ve', 'Zona Industrial I, Carrera 4, Barquisimeto, Edo. Lara'],
            ['J-31928374-8', 'Cooperativa Agrícola Valle de Quíbor', '0416-6528810', 'ventas@agricolaquibor.com.ve', 'Mercabar Galpón 3, Av. Moyetones, Barquisimeto, Edo. Lara'],
            ['J-29847120-5', 'Licores y Destilados Barquisimeto C.A.', '0251-2549010', 'distribucion@licoresbqto.com.ve', 'Av. Pedro León Torres, Edif. Centro, Barquisimeto, Edo. Lara'],
            ['J-50112233-4', 'Inversiones Empaques del Este C.A.', '0412-5408833', 'ventas@empaquesdeleste.com.ve', 'Av. Intercomunal Cabudare, Zona Comercial, Edo. Lara'],
        ];
        $stmP = $this->biz->prepare("INSERT IGNORE INTO proveedor (documento_legal, nombre, telefono, correo, direccion, estatus) VALUES (?, ?, ?, ?, ?, 1)");
        foreach ($proveedores as $p) {
            $stmP->execute($p);
        }

        // Algunos insumos con stock crítico (<= stock_minimo) para la gráfica "Stock Crítico de Ingredientes"
        $insumos = [
            ['INSUM_VE_01', 'CATEGIN00420260519200547232', 'Harina de Maíz Precocida P.A.N.', 'MEDIAKG23220260519200547232', 1.45, 3.50000000, 10.00000000, 50.00000000],
            ['INSUM_VE_02', 'CATEGIN00320260519200547232', 'Queso Blanco Llanero', 'MEDIAKG23220260519200547232', 5.20, 2.20000000, 6.00000000, 25.00000000],
            ['INSUM_VE_03', 'CATEGIN00320260519200547232', 'Queso de Mano Fresco', 'MEDIAKG23220260519200547232', 6.80, 1.50000000, 5.00000000, 20.00000000],
            ['INSUM_VE_04', 'CATEGIN00720260519200547232', 'Limón Tahití', 'MEDIAKG23220260519200547232', 1.80, 1.80000000, 4.00000000, 15.00000000],
            ['INSUM_VE_05', 'CATEGIN01120260519200547232', 'Ron Añejo Venezolano', 'MEDIALL23220260519200547232', 12.50, 2.40000000, 6.00000000, 30.00000000],
            ['INSUM_VE_06', 'CATEGIN00520260519200547232', 'Papelón en Panela', 'MEDIAKG23220260519200547232', 2.30, 12.00000000, 4.00000000, 25.00000000],
            ['INSUM_VE_07', 'CATEGIN00720260519200547232', 'Plátano Maduro y Verde', 'MEDIAKG23220260519200547232', 1.60, 18.00000000, 5.00000000, 40.00000000],
            ['INSUM_VE_08', 'CATEGIN00420260519200547232', 'Caraotas Negras', 'MEDIAKG23220260519200547232', 2.40, 14.50000000, 4.00000000, 30.00000000],
            ['INSUM_VE_09', 'CATEGIN00720260519200547232', 'Pulpa de Parchita', 'MEDIALL23220260519200547232', 4.10, 3.00000000, 5.00000000, 20.00000000],
            ['INSUM_VE_10', 'CATEGIN01120260519200547232', 'Cocuy de Pecaya Artesanal', 'MEDIALL23220260519200547232', 9.50, 7.50000000, 3.00000000, 18.00000000],
            ['INSUM_VE_11', 'CATEGIN01020260519200547232', 'Envases Biodegradables Delivery', 'MEDIAUN23220260519200547232', 0.35, 45.00000000, 60.00000000, 300.00000000],
            ['INSUM_VE_12', 'CATEGIN00620260519200547232', 'Cerveza Polar Pilsen (Cajas)', 'MEDIAUN23220260519200547232', 1.10, 96.00000000, 24.00000000, 240.00000000],
        ];
        $stmI = $this->biz->prepare("INSERT IGNORE INTO insumo (id_insumo, id_categoria, nombre_insumo, id_unidad_medida, precio_unitario, stock_actual, stock_minimo, stock_maximo, estatus) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)");
        foreach ($insumos as $ins) {
            $stmI->execute($ins);
        }
        // Asegurar stocks críticos en 5 insumos clave por si movimientos previos de prueba los incrementaron
        $critReset = $this->biz->prepare("UPDATE insumo SET stock_actual = ? WHERE id_insumo = ?");
        foreach ([
            ['INSUM_VE_01', 3.50000000],
            ['INSUM_VE_02', 2.20000000],
            ['INSUM_VE_03', 1.50000000],
            ['INSUM_VE_04', 1.80000000],
            ['INSUM_VE_05', 2.40000000],
            ['INSUM_VE_09', 3.00000000],
        ] as [$idI, $stk]) {
            $critReset->execute([$stk, $idI]);
        }

        // Entradas y detalles de entrada con proveedores venezolanos
        $entradas = [
            ['ENTVE_01', 'INSUM_VE_01', 'J-00006372-9', 'MEDIAKG23220260519200547232', 30.0, 'Lote mensual Harina P.A.N. Mercabar', '2026-10-12 09:30:00'],
            ['ENTVE_02', 'INSUM_VE_02', 'J-30482910-4', 'MEDIAKG23220260519200547232', 20.0, 'Queso fresco semanal El Tocuyo', '2026-10-25 08:15:00'],
            ['ENTVE_03', 'INSUM_VE_03', 'J-30482910-4', 'MEDIAKG23220260519200547232', 15.0, 'Queso de mano artesanal', '2026-11-04 08:40:00'],
            ['ENTVE_04', 'INGR000120260611', 'J-40192837-1', 'MEDIAKG23220260519200547232', 25.0, 'Cortes de res y falda para mechar', '2026-11-08 10:00:00'],
            ['ENTVE_05', 'INGR000220260611', 'J-40192837-1', 'MEDIAKG23220260519200547232', 22.0, 'Pechuga fresca sin hueso', '2026-11-12 10:20:00'],
            ['ENTVE_06', 'INSUM_VE_04', 'J-31928374-8', 'MEDIAKG23220260519200547232', 12.0, 'Cosecha fresca Valle de Quíbor', '2026-11-15 07:50:00'],
            ['ENTVE_07', 'INSUM_VE_07', 'J-31928374-8', 'MEDIAKG23220260519200547232', 35.0, 'Plátanos maduros y verdes seleccionados', '2026-11-18 07:45:00'],
            ['ENTVE_08', 'INSUM_VE_05', 'J-29847120-5', 'MEDIALL23220260519200547232', 18.0, 'Reposición barra ron añejo', '2026-11-20 11:10:00'],
            ['ENTVE_09', 'INSUM_VE_10', 'J-29847120-5', 'MEDIALL23220260519200547232', 10.0, 'Botellas Cocuy artesanal Pecaya', '2026-11-22 11:30:00'],
            ['ENTVE_10', 'INSUM_VE_11', 'J-50112233-4', 'MEDIAUN23220260519200547232', 150.0, 'Envases térmicos para delivery', '2026-11-24 14:00:00'],
        ];
        $stmE = $this->biz->prepare("INSERT IGNORE INTO entrada_insumo (id_entrada, id_insumo, documento_proveedor, estatus) VALUES (?, ?, ?, 1)");
        $stmDE = $this->biz->prepare("INSERT IGNORE INTO detalle_entrada (id_detalle, id_entrada, id_unidad_medida, cantidad, descripcion, fecha) VALUES (?, ?, ?, ?, ?, ?)");
        foreach ($entradas as $idx => $e) {
            $stmE->execute([$e[0], $e[1], $e[2]]);
            $stmDE->execute(['DETENTVE_' . str_pad((string)($idx + 1), 2, '0', STR_PAD_LEFT), $e[0], $e[3], $e[4], $e[5], $e[6]]);
        }

        // Kardex movimiento_insumo (48 movimientos balanceados respetando el trigger de stock suficiente)
        $existingMov = (int)$this->biz->query("SELECT COUNT(*) FROM movimiento_insumo WHERE id_movimiento LIKE 'MOVVE_%'")->fetchColumn();
        $insertedMov = 0;
        if ($existingMov < 40) {
            $this->biz->exec("DELETE FROM movimiento_insumo WHERE id_movimiento LIKE 'MOVVE_%'");
            $stmM = $this->biz->prepare("INSERT IGNORE INTO movimiento_insumo (id_movimiento, id_insumo, id_detalle, cantidad, id_unidad_medida, tipo, descripcion, fecha) VALUES (?, ?, NULL, ?, ?, ?, ?, ?)");
            // Insumos holgados para registrar ENTRADA seguida de SALIDA/AJUSTE/MERMA sin disparar stock negativo ni alterar alertas críticas
            $holgados = [
                $insumos[5],  // Papelón (12)
                $insumos[6],  // Plátano (18)
                $insumos[7],  // Caraotas (14.5)
                $insumos[9],  // Cocuy (7.5)
                $insumos[11], // Cerveza Polar (96)
            ];
            for ($k = 1; $k <= 48; $k++) {
                $ins = $holgados[($k - 1) % count($holgados)];
                // Pares impares ENTRADA (5.00), pares SALIDA/MERMA/AJUSTE (0.40..1.20)
                if ($k % 2 === 1) {
                    $tipo = 'ENTRADA';
                    $qty = round(mt_rand(30, 60) / 10, 2);
                } else {
                    $sub = ['SALIDA', 'SALIDA', 'AJUSTE', 'MERMA'];
                    $tipo = $sub[($k / 2) % count($sub)];
                    $qty = round(mt_rand(4, 15) / 10, 2);
                }
                $days = 48 - $k;
                $hr = str_pad((string)mt_rand(8, 21), 2, '0', STR_PAD_LEFT);
                $mn = str_pad((string)mt_rand(0, 59), 2, '0', STR_PAD_LEFT);
                $f = date('Y-m-d', strtotime("-{$days} days")) . " {$hr}:{$mn}:00";
                $desc = match ($tipo) {
                    'ENTRADA' => "Recepción de proveedor - {$ins[2]}",
                    'SALIDA' => "Consumo diario cocina/barra - {$ins[2]}",
                    'AJUSTE' => "Ajuste de inventario semanal - {$ins[2]}",
                    'MERMA' => "Merma por preparación - {$ins[2]}",
                };
                $stmM->execute([
                    'MOVVE_' . str_pad((string)$k, 4, '0', STR_PAD_LEFT),
                    $ins[0],
                    $qty,
                    $ins[3],
                    $tipo,
                    $desc,
                    $f,
                ]);
                $insertedMov++;
            }
        }

        return [
            'proveedores' => (int)$this->biz->query("SELECT COUNT(*) FROM proveedor WHERE estatus = 1")->fetchColumn(),
            'insumos' => (int)$this->biz->query("SELECT COUNT(*) FROM insumo WHERE estatus = 1")->fetchColumn(),
            'movimientos' => $insertedMov,
        ];
    }

    private function seedPedidosYDetalleYPagos(array $clientes, array $empleados, array $mesas, array $productos): array
    {
        $existing = (int)$this->biz->query("SELECT COUNT(*) FROM pedido WHERE id_pedido LIKE 'PEDVE_%'")->fetchColumn();
        if ($existing >= 140) {
            return ['pedidos' => 0, 'detalles' => 0, 'pagos' => 0];
        }

        $empCedulas = array_column($empleados, 'cedula');
        $metodos = [
            'METOD00420260519200547232', // Pago Móvil (peso alto en VE)
            'METOD00420260519200547232',
            'METOD00420260519200547232',
            'METOD00320260519200547232', // Tarjeta de Débito
            'METOD00320260519200547232',
            'METOD00120260519200547232', // Efectivo
            'METOD00120260519200547232',
            'METOD00520260519200547232', // Transferencia
            'METOD00220260519200547232', // Tarjeta de Crédito
        ];
        $bancosVe = ['0102', '0134', '0105', '0108', '0191', '0114'];
        $indicaciones = [
            null,
            null,
            'Sin cebolla, con guasacaca aparte',
            'Bien cocido, salsa tártara extra',
            'Para compartir en el centro de la mesa',
            'Sin picante, empaque separado para llevar',
            'Extra queso rallado llanero',
            'Hielo aparte en la bebida',
        ];
        $observaciones = [
            'Consumo en salón - Atención rápida',
            'Delivery Urb. Nueva Segovia, Barquisimeto',
            'Delivery Av. Lara con Calle 8',
            'Delivery Cabudare Urb. Valle Hondo',
            'Cliente retira en barra',
            'Mesa familiar de fin de semana',
            'Almuerzo ejecutivo oficina',
            'Celebración cumpleaños',
        ];

        $stmPed = $this->biz->prepare(
            "INSERT IGNORE INTO pedido (id_pedido, cedula_cliente, cedula_empleado, id_mesa, tipo_pedido, fecha_pedido, fecha_entrega, estado, observacion, impuesto, total)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmDet = $this->biz->prepare(
            "INSERT IGNORE INTO detalle_pedido (id_detalle, id_pedido, id_producto, cantidad, precio_unitario, indicacion, extras, removidos)
             VALUES (?, ?, ?, ?, ?, ?, NULL, NULL)"
        );
        $stmPag = $this->biz->prepare(
            "INSERT IGNORE INTO pago (id_pago, id_pedido, id_metodo_pago, monto, tasa_actual, referencia, fecha)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );

        $cntPed = 0;
        $cntDet = 0;
        $cntPag = 0;

        // 150 pedidos entre abril 2026 y hoy (2026-11-27), ponderando último trimestre
        for ($i = 1; $i <= 150; $i++) {
            $idPed = 'PEDVE_' . str_pad((string)$i, 4, '0', STR_PAD_LEFT);

            if ($i <= 6) {
                $daysAgo = 0; // Hoy 2026-11-27
            } elseif ($i <= 24) {
                $daysAgo = mt_rand(1, 7);
            } elseif ($i <= 75) {
                $daysAgo = mt_rand(8, 35);
            } elseif ($i <= 120) {
                $daysAgo = mt_rand(36, 120);
            } else {
                $daysAgo = mt_rand(121, 235);
            }

            $hr = str_pad((string)mt_rand(11, 22), 2, '0', STR_PAD_LEFT);
            $mn = str_pad((string)mt_rand(0, 59), 2, '0', STR_PAD_LEFT);
            $sc = str_pad((string)mt_rand(0, 59), 2, '0', STR_PAD_LEFT);
            $fechaPed = date('Y-m-d', strtotime("-{$daysAgo} days")) . " {$hr}:{$mn}:{$sc}";
            $fechaEnt = date('Y-m-d H:i:s', strtotime($fechaPed) + mt_rand(18, 45) * 60);

            $rTipo = mt_rand(1, 100);
            if ($rTipo <= 56) {
                $tipo = 'MESA';
                $idMesa = $mesas[array_rand($mesas)]['id_mesa'];
                $obs = $observaciones[($i % 4 === 0) ? 7 : (($i % 2 === 0) ? 5 : 0)];
            } elseif ($rTipo <= 82) {
                $tipo = 'DELIVERY';
                $idMesa = null;
                $obs = $observaciones[1 + ($i % 3)];
            } else {
                $tipo = 'LLEVAR';
                $idMesa = null;
                $obs = $observaciones[($i % 2 === 0) ? 4 : 6];
            }

            if ($daysAgo === 0) {
                $estadosHoy = ['PENDIENTE', 'CONFIRMADO', 'PREPARANDO', 'LISTO', 'PAGADO', 'PAGADO'];
                $estado = $estadosHoy[($i - 1) % count($estadosHoy)];
            } elseif ($daysAgo <= 3) {
                $estadosRec = ['PAGADO', 'PAGADO', 'ENTREGADO', 'LISTO', 'CONFIRMADO', 'CANCELADO'];
                $estado = $estadosRec[$i % count($estadosRec)];
            } else {
                $estado = ($i % 25 === 0) ? 'CANCELADO' : (($i % 7 === 0) ? 'ENTREGADO' : 'PAGADO');
            }

            // Dar peso extra de cliente frecuente a Carolina Sánchez para un KPI "Cliente del Mes" realista
            if ($i <= 16 && in_array('V-13847291', $clientes, true)) {
                $cli = 'V-13847291';
            } else {
                $cli = $clientes[array_rand($clientes)];
            }
            $emp = $empCedulas[array_rand($empCedulas)];

            // 1 a 4 productos distintos por pedido
            $numItems = mt_rand(1, 4);
            $pickedKeys = (array)array_rand($productos, min($numItems, count($productos)));
            $subtotal = 0.0;
            $lines = [];
            foreach ($pickedKeys as $idxK => $pk) {
                $pr = $productos[$pk];
                $qty = ($pr['tipo_producto'] === 'BARRA' || $pr['tipo_producto'] === 'RETAIL') ? mt_rand(1, 4) : mt_rand(1, 3);
                $price = (float)$pr['precio'];
                $subtotal += $price * $qty;
                $lines[] = [
                    'id_det' => 'DETVE_' . str_pad((string)$i, 4, '0', STR_PAD_LEFT) . '_' . ($idxK + 1),
                    'id_prod' => $pr['id_producto'],
                    'qty' => $qty,
                    'price' => $price,
                    'ind' => $indicaciones[array_rand($indicaciones)],
                ];
            }

            $impuesto = round($subtotal * 0.16, 2);
            $total = round($subtotal + $impuesto, 2);

            $stmPed->execute([
                $idPed,
                $cli,
                $emp,
                $idMesa,
                $tipo,
                $fechaPed,
                in_array($estado, ['ENTREGADO', 'PAGADO'], true) ? $fechaEnt : null,
                $estado,
                $obs,
                $impuesto,
                $total,
            ]);
            if ($stmPed->rowCount() > 0) {
                $cntPed++;
            }

            foreach ($lines as $ln) {
                $stmDet->execute([$ln['id_det'], $idPed, $ln['id_prod'], $ln['qty'], $ln['price'], $ln['ind']]);
                if ($stmDet->rowCount() > 0) {
                    $cntDet++;
                }
            }

            if (in_array($estado, ['PAGADO', 'ENTREGADO', 'CONFIRMADO'], true)) {
                $idMetodo = $metodos[array_rand($metodos)];
                $banco = $bancosVe[array_rand($bancosVe)];
                $numRef = str_pad((string)mt_rand(100000, 999999), 6, '0', STR_PAD_LEFT);
                $ref = match ($idMetodo) {
                    'METOD00420260519200547232' => "PM-{$banco}-{$numRef}",
                    'METOD00320260519200547232' => "POS-{$banco}-{$numRef}",
                    'METOD00520260519200547232' => "TRF-{$banco}-{$numRef}",
                    'METOD00220260519200547232' => "TDC-{$banco}-{$numRef}",
                    default => "EFEC-CAJA-{$numRef}",
                };
                $tasa = round(45.50 + ($daysAgo < 30 ? 3.20 : 0.80), 2);
                $stmPag->execute([
                    'PAGVE_' . str_pad((string)$i, 4, '0', STR_PAD_LEFT),
                    $idPed,
                    $idMetodo,
                    $total,
                    $tasa,
                    $ref,
                    $fechaPed,
                ]);
                if ($stmPag->rowCount() > 0) {
                    $cntPag++;
                }
            }
        }

        return ['pedidos' => $cntPed, 'detalles' => $cntDet, 'pagos' => $cntPag];
    }

    private function seedReservaciones(array $clientes, array $mesas): array
    {
        $existing = (int)$this->biz->query("SELECT COUNT(*) FROM reservacion WHERE id_reservacion LIKE 'RESVE_%'")->fetchColumn();
        if ($existing >= 100) {
            return ['reservaciones' => 0];
        }

        $stmRes = $this->biz->prepare(
            "INSERT IGNORE INTO reservacion (id_reservacion, cedula_cliente, fecha, hora, hora_fin, id_mesa, estado, cantidad_personas)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmAsig = $this->biz->prepare(
            "INSERT IGNORE INTO asignacion_mesa (id_asignacion, id_reservacion, id_mesa) VALUES (?, ?, ?)"
        );

        $franjas = [
            ['12:30:00', '14:30:00'],
            ['13:00:00', '15:00:00'],
            ['14:00:00', '16:00:00'],
            ['18:30:00', '20:30:00'],
            ['19:00:00', '21:00:00'],
            ['20:00:00', '22:00:00'],
            ['20:30:00', '22:30:00'],
        ];

        $cnt = 0;
        // 110 reservaciones entre 2026-04-01 y 2026-12-20
        for ($i = 1; $i <= 110; $i++) {
            $idRes = 'RESVE_' . str_pad((string)$i, 4, '0', STR_PAD_LEFT);
            if ($i <= 14) {
                // Próximas reservas (hoy .. +20 días) para calendario y reportes futuros
                $offset = mt_rand(0, 20);
                $fecha = date('Y-m-d', strtotime("+{$offset} days"));
                $estado = ($offset === 0 || $i % 3 !== 0) ? 'CONFIRMADA' : 'PENDIENTE';
            } else {
                // Histórico repartido en 8 meses (abril a noviembre 2026)
                $daysAgo = ($i <= 52) ? mt_rand(1, 35) : mt_rand(36, 235);
                $fecha = date('Y-m-d', strtotime("-{$daysAgo} days"));
                $rEst = mt_rand(1, 100);
                if ($rEst <= 52) {
                    $estado = 'COMPLETADA';
                } elseif ($rEst <= 78) {
                    $estado = 'CONFIRMADA';
                } elseif ($rEst <= 90) {
                    $estado = 'PENDIENTE';
                } else {
                    $estado = 'CANCELADA';
                }
            }

            $fr = $franjas[$i % count($franjas)];
            $mesa = $mesas[$i % count($mesas)];
            $pers = max(2, min((int)$mesa['capacidad'], mt_rand(2, 6)));
            // Dar peso extra de cliente frecuente a Carolina Sánchez para un KPI "Cliente del Mes" realista
            if ($i <= 16 && in_array('V-13847291', $clientes, true)) {
                $cli = 'V-13847291';
            } else {
                $cli = $clientes[array_rand($clientes)];
            }

            $stmRes->execute([$idRes, $cli, $fecha, $fr[0], $fr[1], $mesa['id_mesa'], $estado, $pers]);
            if ($stmRes->rowCount() > 0) {
                $cnt++;
            }
            $stmAsig->execute(['ASIGVE_' . str_pad((string)$i, 4, '0', STR_PAD_LEFT), $idRes, $mesa['id_mesa']]);
        }

        return ['reservaciones' => $cnt];
    }

    private function seedAsistenciasTurnosYPermisos(array $empleados): array
    {
        // Turnos claros
        $turnos = [
            ['TURVE_MATUTINO', 'Turno Matutino', '08:00:00', '16:00:00', 15],
            ['TURVE_VESPERTINO', 'Turno Vespertino', '14:00:00', '22:00:00', 15],
            ['TURVE_NOCTURNO', 'Turno Nocturno Barra', '17:00:00', '01:00:00', 15],
            ['TURVE_FINSEMANA', 'Turno Fin de Semana', '11:00:00', '23:00:00', 15],
        ];
        $stmT = $this->biz->prepare("INSERT IGNORE INTO turno (id_turno, nombre, hora_inicio, hora_fin, minuto_tolerancia, estatus) VALUES (?, ?, ?, ?, ?, 1)");
        foreach ($turnos as $t) {
            $stmT->execute($t);
        }

        // Tipos de permiso venezolanos
        $tiposPerm = [
            ['TIPOVE_DUELO', 'Permiso por Duelo Familiar'],
            ['TIPOVE_MAT', 'Licencia Maternidad / Paternidad'],
            ['TIPOVE_CAP', 'Capacitación Gastronómica'],
        ];
        $stmTP = $this->biz->prepare("INSERT IGNORE INTO tipo_permiso (id_tipo_permiso, nombre, estatus) VALUES (?, ?, 1)");
        foreach ($tiposPerm as $tp) {
            $stmTP->execute($tp);
        }

        $empCedulas = array_column($empleados, 'cedula');
        $turnIds = $this->biz->query("SELECT id_turno FROM turno WHERE estatus = 1")->fetchAll(PDO::FETCH_COLUMN);
        if (empty($turnIds)) {
            $turnIds = ['TURVE_MATUTINO'];
        }

        // Planificador de turnos últimos 21 días
        $stmPT = $this->biz->prepare("INSERT IGNORE INTO planificador_turno (id_planificador_turno, cedula_empleado, id_turno, fecha) VALUES (?, ?, ?, ?)");
        for ($d = 0; $d < 14; $d++) {
            $f = date('Y-m-d', strtotime("-{$d} days"));
            foreach (array_slice($empCedulas, 0, 8) as $ei => $ced) {
                $stmPT->execute(['PTVE_' . $d . '_' . $ei, $ced, $turnIds[($d + $ei) % count($turnIds)], $f]);
            }
        }

        // Asistencias en octubre y noviembre 2026 incluyendo HOY (2026-11-27)
        $existingAsis = (int)$this->biz->query("SELECT COUNT(*) FROM asistencia WHERE id_asistencia LIKE 'ASISVE_%'")->fetchColumn();
        $cntAsis = 0;
        if ($existingAsis < 120) {
            $stmAs = $this->biz->prepare(
                "INSERT IGNORE INTO asistencia (id_asistencia, cedula_empleado, tipo_marcacion, fecha, hora, estado, observacion)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $obsMap = [
                'A_TIEMPO' => 'Marcaje biométrico puntual en sede',
                'TARDE' => 'Retraso por tráfico en Av. Lara / transporte',
                'FALTA' => 'Ausencia reportada a supervisión RRHH',
            ];
            $seq = 1;
            for ($d = 0; $d <= 30; $d++) {
                $fecha = date('Y-m-d', strtotime("-{$d} days"));
                $sampleEmps = ($d === 0) ? array_slice($empCedulas, 0, 14) : array_slice($empCedulas, $d % 5, 6);
                foreach ($sampleEmps as $ced) {
                    $r = mt_rand(1, 100);
                    $est = ($r <= 74) ? 'A_TIEMPO' : (($r <= 91) ? 'TARDE' : 'FALTA');
                    $horaEnt = ($est === 'A_TIEMPO') ? '07:' . str_pad((string)mt_rand(48, 59), 2, '0', STR_PAD_LEFT) . ':00'
                             : (($est === 'TARDE') ? '08:' . str_pad((string)mt_rand(16, 45), 2, '0', STR_PAD_LEFT) . ':00' : '00:00:00');
                    $stmAs->execute([
                        'ASISVE_' . str_pad((string)$seq++, 4, '0', STR_PAD_LEFT),
                        $ced,
                        'ENTRADA',
                        $fecha,
                        $horaEnt,
                        $est,
                        $obsMap[$est],
                    ]);
                    if ($stmAs->rowCount() > 0) {
                        $cntAsis++;
                    }
                    if ($d > 0 && $est !== 'FALTA' && $seq % 2 === 0) {
                        $stmAs->execute([
                            'ASISVE_' . str_pad((string)$seq++, 4, '0', STR_PAD_LEFT),
                            $ced,
                            'SALIDA',
                            $fecha,
                            '16:05:00',
                            'A_TIEMPO',
                            'Cierre normal de jornada',
                        ]);
                        if ($stmAs->rowCount() > 0) {
                            $cntAsis++;
                        }
                    }
                }
            }
        }

        // Permisos laborales variados usando tipos de permiso realmente activos en BD
        $permIds = $this->biz->query("SELECT id_tipo_permiso FROM tipo_permiso WHERE estatus = 1")->fetchAll(PDO::FETCH_COLUMN);
        if (empty($permIds)) {
            $permIds = ['TIPOVE_CAP'];
        }
        $stmPerm = $this->biz->prepare(
            "INSERT IGNORE INTO permiso_laboral (id_permiso, id_tipo_permiso, cedula_empleado, fecha_inicio, fecha_fin, fecha_solicitud, fecha_aprobacion, estado, estatus)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)"
        );
        $cntPerm = 0;
        for ($p = 1; $p <= 12; $p++) {
            $ced = $empCedulas[$p % count($empCedulas)];
            $fi = date('Y-m-d', strtotime("-" . ($p * 4) . " days"));
            $ff = date('Y-m-d', strtotime($fi . " +" . ($p % 3 + 1) . " days"));
            $est = ($p <= 6) ? 'APROBADO' : (($p <= 9) ? 'PENDIENTE' : 'RECHAZADO');
            $fAprob = ($est !== 'PENDIENTE') ? $fi . ' 10:00:00' : null;
            $stmPerm->execute([
                'PERMVE_' . str_pad((string)$p, 3, '0', STR_PAD_LEFT),
                $permIds[$p % count($permIds)],
                $ced,
                $fi,
                $ff,
                $fi . ' 08:30:00',
                $fAprob,
                $est,
            ]);
            if ($stmPerm->rowCount() > 0) {
                $cntPerm++;
            }
        }

        return ['asistencias' => $cntAsis, 'permisos' => $cntPerm];
    }

    private function seedPromocionesNoticiasYBitacora(array $productos, array $usuarios): array
    {
        // Promociones vigentes y navideñas en Venezuela
        $promos = [
            ['PROMOVE_01', '2x1 en Mojitos de Parchita', 'PORCENTAJE', 50.00, 'Todos los jueves y viernes de 5:00 PM a 8:00 PM en Barra y Terraza.', '2026-11-01', '2026-12-20', '17:00:00', '20:00:00'],
            ['PROMOVE_02', 'Combo Familiar Cabimero', 'MONTO_FIJO', 6.00, 'Descuento especial ordenando 2 Arepas Cabimeras + Jarra de Papelón con Limón.', '2026-11-10', '2026-12-31', '12:00:00', '22:00:00'],
            ['PROMOVE_03', 'Jueves de Tapas Larenses', 'PORCENTAJE', 20.00, '20% de descuento en Tequeños, Empanadas y Parrillita de Tapas.', '2026-10-15', '2026-12-15', '18:00:00', '23:00:00'],
            ['PROMOVE_04', 'Almuerzo Ejecutivo Criollo', 'PORCENTAJE', 15.00, 'Pabellón Criollo o Asado Negro con bebida natural de lunes a viernes.', '2026-11-01', '2026-12-30', '12:00:00', '15:30:00'],
            ['PROMOVE_05', 'Noche de Cocuy y Parrilla', 'MONTO_FIJO', 5.00, 'Descuento en Churrasco Barquisimetano acompañado de Cocuy Sour.', '2026-11-20', '2026-12-28', '19:00:00', '23:30:00'],
        ];
        $stmPr = $this->biz->prepare("INSERT IGNORE INTO promocion (id_promocion, nombre, tipo_descuento, valor_descuento, descripcion, fecha_inicio, fecha_fin, hora_inicio, hora_fin, imagen) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULL)");
        $stmPP = $this->biz->prepare("INSERT IGNORE INTO planificador_promocion (id_planificador, id_producto, id_promocion) VALUES (?, ?, ?)");
        $cntPromo = 0;
        foreach ($promos as $idx => $pr) {
            $stmPr->execute($pr);
            if ($stmPr->rowCount() > 0) {
                $cntPromo++;
            }
            $prodId = $productos[$idx % count($productos)]['id_producto'];
            $stmPP->execute(['PLANPVE_' . ($idx + 1), $prodId, $pr[0]]);
        }

        // Noticias operativas / eventos en Barquisimeto
        $noticias = [
            ['NOTVE_01', 'V-12345678', 'Temporada Navideña 2026 en Good Vibes', 'Menú especial decembrino y reservas grupales', 'Abrimos agenda de reservaciones para cenas corporativas y familiares de fin de año en Salón Principal, VIP y Patio Colonial en Barquisimeto.', 'EXITO', '2026-11-25 10:00:00'],
            ['NOTVE_02', 'V-00000000', 'Actualización Tasa BCV y Pago Móvil', 'Verificación automática de referencias', 'Se recuerda al equipo de caja validar todas las referencias de Pago Móvil y transferencias con el comprobante al momento de facturar.', 'INFO', '2026-11-24 09:00:00'],
            ['NOTVE_03', 'V-18452310', 'Alerta de Stock Crítico en Lácteos y Harina', 'Requisición semanal pendiente', 'Solicitar reposición urgente de Harina P.A.N., Queso Blanco Llanero y Queso de Mano con nuestros proveedores de El Tocuyo y Mercabar.', 'ALERTA', '2026-11-26 16:30:00'],
            ['NOTVE_04', 'V-22671834', 'Noche Acústica en Terraza Good Vibes', 'Música en vivo este viernes y sábado', 'Disfruta de música acústica en vivo desde las 8:00 PM con promociones en Cocuy Sour Larense y Mojitos de Parchita.', 'INFO', '2026-11-27 08:00:00'],
        ];
        $stmNot = $this->sec->prepare("INSERT IGNORE INTO noticia (id_noticia, cedula, titulo, subtitulo, contenido, tipo, fecha_publicacion, estatus) VALUES (?, ?, ?, ?, ?, ?, ?, 1)");
        $cntNot = 0;
        foreach ($noticias as $n) {
            $stmNot->execute($n);
            if ($stmNot->rowCount() > 0) {
                $cntNot++;
            }
        }

        // Bitácora realista en goobv-usuarios (120 eventos variados)
        $existingBit = (int)$this->sec->query("SELECT COUNT(*) FROM bitacora WHERE id_bitacora LIKE 'BITVE_%'")->fetchColumn();
        $cntBit = 0;
        if ($existingBit < 100) {
            $modAcciones = [
                ['PEDIDOS', 'REGISTRAR', 'Registro de pedido POS en Salón Principal / Delivery'],
                ['PEDIDOS', 'CAMBIAR_ESTADO', 'Actualización de estado de comanda a PAGADO'],
                ['RESERVACIONES', 'REGISTRAR', 'Nueva reservación de mesa confirmada para cliente'],
                ['RESERVACIONES', 'MODIFICAR', 'Confirmación y asignación de mesa en Patio Colonial'],
                ['MENU', 'ACTUALIZAR', 'Actualización de precio y disponibilidad de plato en menú'],
                ['CLIENTES', 'REGISTRAR', 'Alta de cliente venezolano en directorio'],
                ['ASISTENCIA', 'MARCAR', 'Registro de asistencia de personal en turno'],
                ['INSUMO', 'ENTRADA', 'Ingreso de inventario de proveedor venezolano'],
                ['PROMOCIONES', 'CONSULTAR', 'Validación de vigencia de promoción nocturna'],
                ['REPORTES', 'PDF', 'Generación de reporte estadístico PDF en Centro de Reportes'],
                ['MESAS', 'CAMBIAR_ESTADO', 'Liberación / ocupación de mesa en tiempo real'],
                ['SEGURIDAD', 'LOGIN', 'Inicio de sesión exitoso en plataforma SICGOV'],
            ];
            $cedsUsr = array_column($usuarios, 'cedula');
            $stmB = $this->sec->prepare("INSERT IGNORE INTO bitacora (id_bitacora, cedula, fecha, modulo, accion, detalle, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?)");
            for ($b = 1; $b <= 120; $b++) {
                $ma = $modAcciones[$b % count($modAcciones)];
                $daysAgo = ($b <= 25) ? mt_rand(0, 3) : mt_rand(4, 45);
                $hr = str_pad((string)mt_rand(8, 22), 2, '0', STR_PAD_LEFT);
                $mn = str_pad((string)mt_rand(0, 59), 2, '0', STR_PAD_LEFT);
                $fechaB = date('Y-m-d', strtotime("-{$daysAgo} days")) . " {$hr}:{$mn}:00";
                $stmB->execute([
                    'BITVE_' . str_pad((string)$b, 4, '0', STR_PAD_LEFT),
                    $cedsUsr[$b % count($cedsUsr)],
                    $fechaB,
                    $ma[0],
                    $ma[1],
                    $ma[2] . " (#{$b})",
                    '192.168.1.' . (10 + ($b % 40)),
                ]);
                if ($stmB->rowCount() > 0) {
                    $cntBit++;
                }
            }
        }

        return ['promociones' => $cntPromo, 'noticias' => $cntNot, 'bitacora' => $cntBit];
    }
}
