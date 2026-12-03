<?php

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use App\Models\Security\Media;
use App\Core\Database;
use PDO;

/**
 * Pruebas de Integración para el Módulo de Galería y Medios (Media).
 * Evalúa la interacción directa con las bases de datos de seguridad (tabla imagen)
 * y de negocio (tabla producto) para verificar la detección de vínculos e integridad referencial.
 */
class MediaIntegrationTest extends TestCase
{
    private PDO $dbSecurity;
    private PDO $dbBusiness;
    private string $idImagenTest;
    private string $idProductoTest;
    private string $rutaImagenTest;
    private string $nombreArchivoProducto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dbSecurity = Database::getConnection('security');
        $this->dbBusiness = Database::getConnection('business');

        $timestamp = date('YmdHis');
        $this->idImagenTest = 'IMGTEST' . $timestamp;
        $this->idProductoTest = 'PRODTEST' . $timestamp;
        $this->rutaImagenTest = '/assets/img/noticias/integracion_' . $timestamp . '.jpg';
        $this->nombreArchivoProducto = 'producto_' . $timestamp . '.png';

        $this->limpiarDatosPrueba();

        // 1. Insertar registro de prueba en la tabla polimórfica 'imagen' (Security)
        $stmtImg = $this->dbSecurity->prepare("INSERT INTO imagen (id_imagen, entidad_tipo, entidad_id, direccion, es_principal) 
                                               VALUES (:id_img, 'NOTICIA', 'NOTC_TEST_001', :dir, 1)");
        $stmtImg->execute([
            ':id_img' => $this->idImagenTest,
            ':dir' => $this->rutaImagenTest
        ]);

        // 2. Insertar registro de prueba en la tabla 'producto' (Business)
        // Se asume categoria existente o dummy
        $stmtCat = $this->dbBusiness->prepare("INSERT IGNORE INTO categoria_producto (id_categoria, nombre_categoria, estatus) 
                                               VALUES ('CAT_TEST_MED', 'Categoría Test Media', 1)");
        $stmtCat->execute();

        $stmtProd = $this->dbBusiness->prepare("INSERT INTO producto (id_producto, id_categoria, nombre_producto, descripcion, precio, imagen, estatus) 
                                                VALUES (:id_prod, 'CAT_TEST_MED', 'Producto Test Media', 'Descripción de prueba', 9.99, :img, 1)");
        $stmtProd->execute([
            ':id_prod' => $this->idProductoTest,
            ':img' => $this->nombreArchivoProducto
        ]);
    }

    protected function tearDown(): void
    {
        $this->limpiarDatosPrueba();
        parent::tearDown();
    }

    private function limpiarDatosPrueba(): void
    {
        if (isset($this->dbSecurity)) {
            $this->dbSecurity->exec("DELETE FROM imagen WHERE id_imagen LIKE 'IMGTEST%'");
        }
        if (isset($this->dbBusiness)) {
            $this->dbBusiness->exec("DELETE FROM producto WHERE id_producto LIKE 'PRODTEST%'");
            $this->dbBusiness->exec("DELETE FROM categoria_producto WHERE id_categoria = 'CAT_TEST_MED'");
        }
    }

    // =========================================================================
    // 1. VINCULACIONES REALES MULTI-ESQUEMA
    // =========================================================================

    /**
     * Prueba que el modelo Media detecte correctamente la vinculación en la tabla imagen (Security).
     */
    public function testDeteccionVinculacionRealEnTablaImagenSeguridad(): void
    {
        $media = new Media();
        $vinculos = $media->obtenerVinculaciones($this->rutaImagenTest);

        $this->assertIsArray($vinculos);
        $this->assertNotEmpty($vinculos, 'Debe encontrar la vinculación en la tabla imagen');

        $encontrado = false;
        foreach ($vinculos as $v) {
            if ($v['tipo'] === 'NOTICIA' && $v['id'] === 'NOTC_TEST_001') {
                $encontrado = true;
                $this->assertEquals('Tabla Imagen', $v['origen']);
                break;
            }
        }

        $this->assertTrue($encontrado, 'La vinculación debe reflejar entidad_tipo NOTICIA y entidad_id NOTC_TEST_001');
    }

    /**
     * Prueba que el modelo Media detecte correctamente la vinculación en la tabla producto (Business).
     */
    public function testDeteccionVinculacionRealEnTablaProductoNegocio(): void
    {
        $media = new Media();
        $rutaCompleta = '/assets/img/productos/' . $this->nombreArchivoProducto;
        $vinculos = $media->obtenerVinculaciones($rutaCompleta);

        $this->assertIsArray($vinculos);
        $this->assertNotEmpty($vinculos, 'Debe encontrar la vinculación en la tabla producto');

        $encontrado = false;
        foreach ($vinculos as $v) {
            if ($v['tipo'] === 'PRODUCTO' && $v['id'] === $this->idProductoTest) {
                $encontrado = true;
                $this->assertEquals('Producto Test Media', $v['nombre']);
                $this->assertEquals('Tabla Producto', $v['origen']);
                break;
            }
        }

        $this->assertTrue($encontrado, 'La vinculación debe reflejar el producto en el esquema de negocio');
    }

    /**
     * Prueba que el borrado sin forzar sea bloqueado al detectar vinculaciones reales en la base de datos.
     */
    public function testBloqueoDeBorradoEnBaseDeDatosRealCuandoExisteVinculo(): void
    {
        $media = new Media();
        $resultado = $media->eliminarArchivo($this->rutaImagenTest, false);

        $this->assertFalse($resultado['success'], 'No debe permitir borrar una imagen vinculada');
        $this->assertStringContainsString('está vinculado a registros en la base de datos', $resultado['message']);
    }

    /**
     * Prueba que una imagen sin vínculos en ninguna base de datos retorne arreglo vacío.
     */
    public function testImagenSinVinculosRetornaArregloVacio(): void
    {
        $media = new Media();
        $vinculos = $media->obtenerVinculaciones('/assets/img/uploads/archivo_sin_asociar_999.png');

        $this->assertIsArray($vinculos);
        $this->assertEmpty($vinculos);
    }

    public function testListarArchivosRetornaColeccionDeImagenes(): void
    {
        $media = new Media();
        $archivos = $media->listarArchivos('public/img');

        $this->assertIsArray($archivos, 'El método listarArchivos debe retornar un array');
    }
}
